<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Services\BillingService;

/** Billing by verified bank transfer: states, reminders, grace, pause (never during an exam), payment, approval, rejection. */
final class BillingTest extends TenantTestCase
{
    private int $admin;
    private int $owner;
    private int $basic;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['payments', 'notifications', 'school_exam_classes', 'school_exam_papers', 'school_exams'] as $t) {
            $pdo->exec('DELETE FROM `cbt_' . $t . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->owner = (int) ($pdo->query("SELECT id FROM cbt_users WHERE role = 'owner' LIMIT 1")->fetchColumn() ?: $this->admin);
        $this->basic = (int) $pdo->query("SELECT id FROM cbt_plans WHERE code = 'basic'")->fetchColumn();
        $trial = (int) $pdo->query("SELECT id FROM cbt_plans WHERE code = 'trial'")->fetchColumn();
        $pdo->prepare("UPDATE cbt_schools SET status = 'trial', plan_id = ?, trial_ends_at = ?, subscription_ends_at = NULL, suspend_reason = NULL, billing_reminded = NULL WHERE id = ?")
            ->execute([$trial, gmdate('Y-m-d', strtotime('+10 days')), $this->schoolA]);
    }

    private function billing(): BillingService
    {
        return $this->c->get(BillingService::class);
    }

    private function school(): array
    {
        return $this->billing()->school($this->schoolA);
    }

    private function day(int $offset): string
    {
        return gmdate('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days'));
    }

    public function testStatesAcrossTheTrial(): void
    {
        self::assertSame(['trial', 10], [BillingService::state($this->school())['state'], BillingService::state($this->school())['days']]);
        self::assertSame('trial', BillingService::state($this->school(), $this->day(10))['state'], 'The last day still counts.');
        self::assertSame('due', BillingService::state($this->school(), $this->day(11))['state']);
        $this->pdo()->exec("UPDATE cbt_schools SET status = 'active', trial_ends_at = NULL, subscription_ends_at = NULL WHERE id = {$this->schoolA}");
        self::assertSame('managed', BillingService::state($this->school())['state'], 'Schools without an end date are never paused automatically.');
    }

    public function testRemindersOncePerMilestoneThenGraceThenPause(): void
    {
        $b = $this->billing();
        self::assertSame(['reminded' => 0, 'locked' => 0], $b->daily($this->day(0)), '10 days left: nothing yet.');
        self::assertSame(1, $b->daily($this->day(3))['reminded'], '7 days left');
        self::assertSame(0, $b->daily($this->day(3))['reminded'], 'Not twice the same day.');
        self::assertSame(1, $b->daily($this->day(9))['reminded'], '1 day left');
        self::assertSame(1, $b->daily($this->day(12))['reminded'], 'Ended: payment due, grace running.');
        self::assertSame(0, $b->daily($this->day(17))['locked'], 'Still inside the 7-day grace period.');
        self::assertSame('trial', $this->school()['status']);
        self::assertSame(1, $b->daily($this->day(18))['locked'], 'Grace over: paused.');
        self::assertSame(['suspended', 'payment'], [$this->school()['status'], $this->school()['suspend_reason']]);
        self::assertTrue($b->isPaymentLock($this->schoolA));
    }

    public function testNeverPausedDuringARunningExam(): void
    {
        $this->pdo()->prepare("INSERT INTO cbt_school_exams (school_id, title, type, starts_at, ends_at, duration_minutes, settings, status, created_at, updated_at) VALUES (?, 'Live', 'test', ?, ?, 30, '{}', 'published', ?, ?)")
            ->execute([$this->schoolA, gmdate('Y-m-d H:i:s', time() - 600), gmdate('Y-m-d H:i:s', time() + 3600), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
        $this->pdo()->exec("UPDATE cbt_schools SET trial_ends_at = '" . $this->day(-30) . "' WHERE id = {$this->schoolA}");
        self::assertSame(0, $this->billing()->daily()['locked']);
        self::assertSame('trial', $this->school()['status']);
    }

    public function testPaymentIsReportedThenApprovedAndTheSchoolIsActiveAgain(): void
    {
        $this->pdo()->exec("UPDATE cbt_schools SET status = 'suspended', suspend_reason = 'payment' WHERE id = {$this->schoolA}");
        $b = $this->billing();
        $bad = $b->submit($this->schoolA, $this->admin, ['plan_id' => $this->basic, 'amount' => '', 'paid_on' => $this->day(5), 'payer_name' => 'X'], null);
        self::assertSame(['amount', 'paid_on', 'payer_name'], array_keys($bad['errors']));
        $ok = $b->submit($this->schoolA, $this->admin, ['plan_id' => $this->basic, 'amount' => '₦6,000', 'paid_on' => $this->day(0), 'payer_name' => 'Bursar Ade'], null);
        self::assertSame([], $ok['errors']);
        self::assertSame(600000, (int) $b->payment((int) $ok['id'])['amount_kobo']);
        self::assertNotSame([], $b->submit($this->schoolA, $this->admin, ['plan_id' => $this->basic, 'amount' => '6000', 'paid_on' => $this->day(0), 'payer_name' => 'Bursar Ade'], null)['errors'], 'One waiting payment at a time.');
        self::assertSame('suspended', $this->school()['status'], 'Reporting a payment unlocks nothing.');

        $done = $b->approve((int) $ok['id'], $this->owner, 'seen in OPay');
        $school = $this->school();
        self::assertSame(['active', null, $this->basic, $done['end']], [$school['status'], $school['suspend_reason'], (int) $school['plan_id'], $school['subscription_ends_at']]);
        self::assertGreaterThan($this->day(25), $done['end']);
        self::assertSame(0, $b->revenue()['pendingCount']);
        self::assertSame(600000, $b->revenue()['total']);
        $this->expectException(\RuntimeException::class);
        $b->approve((int) $ok['id'], $this->owner);
    }

    public function testRejectedPaymentChangesNothingAndTheSchoolCanReportAgain(): void
    {
        $b = $this->billing();
        $first = $b->submit($this->schoolA, $this->admin, ['plan_id' => $this->basic, 'amount' => '6000', 'paid_on' => $this->day(0), 'payer_name' => 'Bursar Ade'], null);
        $b->reject((int) $first['id'], $this->owner, 'Not in our account');
        self::assertSame('rejected', $b->payment((int) $first['id'])['status']);
        self::assertSame('trial', $this->school()['status']);
        self::assertSame([], $b->submit($this->schoolA, $this->admin, ['plan_id' => $this->basic, 'amount' => '6000', 'paid_on' => $this->day(0), 'payer_name' => 'Bursar Ade'], null)['errors']);
        self::assertSame(0, $b->revenue()['total']);
    }

    public function testBankDetailsAreChecked(): void
    {
        self::assertSame(['bank', 'number', 'name'], array_keys($this->billing()->saveBank(['bank' => '', 'number' => '123', 'name' => ''], $this->owner)));
        self::assertSame([], $this->billing()->saveBank(['bank' => 'OPay', 'number' => '812 345 6789', 'name' => 'Test Account Name'], $this->owner));
        self::assertSame('8123456789', $this->billing()->bank()['number']);
    }
}
