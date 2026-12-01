<?php
declare(strict_types=1);

namespace ExamCore\Services;

use DateTimeImmutable;
use DateTimeZone;
use ExamCore\Core\Database;
use ExamCore\Models\Plan;
use ExamCore\Models\PlatformSettings;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Plans and payments by bank transfer, verified by the platform owner.
 *
 * Life of a school:
 *   trial   30 days free (Free trial plan) → reminders 7, 3 and 1 day before the end
 *   due     the end date has passed: a 7-day grace period, everything still works, the admin sees a banner
 *   locked  after the grace period: suspended with suspend_reason = 'payment'; students and teachers cannot sign in,
 *           the school admin can still open Billing and pay. Never locked while one of its exams is running.
 *   active  a payment was approved: the plan runs to the end of the paid term (then the same reminders and grace).
 * Schools with no end date (created before billing, or managed by hand by the owner) are never locked automatically.
 * Everything here tolerates a database where update 035 has not been applied yet (billing simply stays quiet).
 */
final class BillingService
{
    public const GRACE_DAYS = 7;
    public const REMIND_AT = [7, 3, 1];
    public const BANK_SETTING = 'bank_details';
    public const MIN_STUDENTS = 20;
    private const TERM_DAYS = 120;

    public function __construct(private readonly Database $database, private readonly Plan $plans, private readonly AuditService $audit, private readonly PushService $push)
    {
    }

    private function pdo(): PDO
    {
        return $this->database->connection();
    }

    private function t(string $table): string
    {
        return $this->database->tablePrefix() . $table;
    }

    public function available(): bool
    {
        try {
            $this->pdo()->query('SELECT suspend_reason FROM ' . $this->t('schools') . ' LIMIT 1');
            $this->pdo()->query('SELECT 1 FROM ' . $this->t('payments') . ' LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    // ---- Where a school stands -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $school a row from School::find
     * @return array{state:string, ends:?string, days:?int, graceEnds:?string, label:string}
     *   state: trial | active | due | locked | managed
     */
    public static function state(array $school, ?string $today = null): array
    {
        $today ??= gmdate('Y-m-d');
        $ends = $school['status'] === 'trial' ? ($school['trial_ends_at'] ?? null) : ($school['subscription_ends_at'] ?? null);
        if ($school['status'] === 'suspended' && ($school['suspend_reason'] ?? null) === 'payment') {
            return ['state' => 'locked', 'ends' => $ends, 'days' => null, 'graceEnds' => null, 'label' => 'Locked until payment'];
        }
        if ($ends === null || $ends === '') {
            return ['state' => 'managed', 'ends' => null, 'days' => null, 'graceEnds' => null, 'label' => $school['status'] === 'trial' ? 'Free trial' : 'Active'];
        }
        $days = (int) round((strtotime($ends . ' 00:00:00 UTC') - strtotime($today . ' 00:00:00 UTC')) / 86400);
        $grace = gmdate('Y-m-d', strtotime($ends . ' UTC +' . self::GRACE_DAYS . ' days'));
        if ($days >= 0) {
            return ['state' => $school['status'] === 'trial' ? 'trial' : 'active', 'ends' => $ends, 'days' => $days, 'graceEnds' => $grace,
                'label' => $school['status'] === 'trial' ? 'Free trial' : 'Active'];
        }
        return ['state' => 'due', 'ends' => $ends, 'days' => $days, 'graceEnds' => $grace, 'label' => 'Payment due'];
    }

    /** Suspended for non-payment (the admin may still reach Billing). */
    public function isPaymentLock(int $schoolId): bool
    {
        try {
            $st = $this->pdo()->prepare('SELECT suspend_reason FROM ' . $this->t('schools') . ' WHERE id = ?');
            $st->execute([$schoolId]);
            return $st->fetchColumn() === 'payment';
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> the school row with suspend_reason */
    public function school(int $schoolId): array
    {
        $st = $this->pdo()->prepare('SELECT s.*, p.code AS plan_code, p.name AS plan_name FROM ' . $this->t('schools') . ' s LEFT JOIN ' . $this->t('plans') . ' p ON p.id = s.plan_id WHERE s.id = ?');
        $st->execute([$schoolId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('School not found.');
    }

    public function activeStudents(int $schoolId): int
    {
        $st = $this->pdo()->prepare('SELECT COUNT(*) FROM ' . $this->t('student_profiles') . " WHERE school_id = ? AND status = 'active'");
        $st->execute([$schoolId]);
        return (int) $st->fetchColumn();
    }

    /** Students billed for a plan: the school's active students, at least MIN_STUDENTS. */
    public static function billable(int $students): int
    {
        return max(self::MIN_STUDENTS, $students);
    }

    /** The term a new payment covers: from the end of what is already paid (or today) to the end of the current school term, or 120 days. */
    public function nextPeriod(int $schoolId, ?string $paidUntil, ?string $today = null): array
    {
        $today ??= gmdate('Y-m-d');
        $start = $paidUntil !== null && $paidUntil > $today ? gmdate('Y-m-d', strtotime($paidUntil . ' UTC +1 day')) : $today;
        $st = $this->pdo()->prepare('SELECT ends_on FROM ' . $this->t('terms') . ' WHERE school_id = ? AND ends_on IS NOT NULL AND ends_on >= ? ORDER BY ends_on LIMIT 1');
        $st->execute([$schoolId, gmdate('Y-m-d', strtotime($start . ' UTC +30 days'))]);
        $termEnd = $st->fetchColumn();
        $end = is_string($termEnd) && $termEnd !== '' ? $termEnd : gmdate('Y-m-d', strtotime($start . ' UTC +' . self::TERM_DAYS . ' days'));
        return [$start, $end];
    }

    // ---- Bank details (Owner Console > Payments > Settings) ------------------------------------

    /** @return array{bank:string, number:string, name:string, note:string} */
    public function bank(): array
    {
        $empty = ['bank' => '', 'number' => '', 'name' => '', 'note' => ''];
        try {
            $st = $this->pdo()->prepare('SELECT setting_value FROM ' . $this->t('platform_settings') . ' WHERE setting_key = ?');
            $st->execute([self::BANK_SETTING]);
            $saved = json_decode((string) $st->fetchColumn(), true);
        } catch (Throwable) {
            return $empty;
        }
        return is_array($saved) ? array_intersect_key($saved, $empty) + $empty : $empty;
    }

    /** @return array<string, string> field => error */
    public function saveBank(array $in, ?int $userId): array
    {
        $clean = static fn (string $k, int $max): string => mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($in[$k] ?? '')))), 0, $max);
        $bank = ['bank' => $clean('bank', 60), 'number' => preg_replace('/\D/', '', (string) ($in['number'] ?? '')) ?? '', 'name' => $clean('name', 100), 'note' => $clean('note', 200)];
        $errors = [];
        if (mb_strlen($bank['bank']) < 2) {
            $errors['bank'] = 'Enter the bank name, e.g. OPay or GTBank.';
        }
        if (strlen($bank['number']) !== 10) {
            $errors['number'] = 'Nigerian account numbers have 10 digits.';
        }
        if (mb_strlen($bank['name']) < 3) {
            $errors['name'] = 'Enter the account name exactly as the bank shows it.';
        }
        if ($errors === []) {
            $this->pdo()->prepare('INSERT INTO ' . $this->t('platform_settings') . ' (setting_key, setting_value, updated_at, updated_by) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)')
                ->execute([self::BANK_SETTING, json_encode($bank), gmdate('Y-m-d H:i:s'), $userId]);
            $this->audit->record('billing.bank', 'Updated the bank details schools pay into');
        }
        return $errors;
    }

    // ---- Payments ------------------------------------------------------------------------------

    /** A short reference to write in the transfer narration, e.g. ACBT-LIBE-7K2Q. */
    public static function reference(string $slug): string
    {
        $code = strtoupper(substr((string) preg_replace('/[^a-z0-9]/i', '', $slug), 0, 4)) ?: 'SCHL';
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $rand = '';
        for ($i = 0; $i < 4; $i++) {
            $rand .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return 'ACBT-' . $code . '-' . $rand;
    }

    /**
     * The school says it has paid. Checked: a paid plan, an amount, a date not in the future, no other payment waiting.
     *
     * @return array{id:?int, errors:array<string,string>}
     */
    public function submit(int $schoolId, int $userId, array $in, ?string $proofPath): array
    {
        $school = $this->school($schoolId);
        $plan = $this->plans->find((int) ($in['plan_id'] ?? 0));
        $errors = [];
        if ($plan === null || !$plan['is_active'] || (int) $plan['price_per_student_kobo'] <= 0) {
            $errors['plan_id'] = 'Choose the plan you paid for.';
        }
        $amount = (int) round((float) str_replace([',', '₦', ' '], '', (string) ($in['amount'] ?? '')) * 100);
        if ($amount < 100) {
            $errors['amount'] = 'Enter the amount you transferred.';
        }
        $paidOn = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['paid_on'] ?? ''), new DateTimeZone('UTC'));
        if ($paidOn === false || $paidOn->format('Y-m-d') > gmdate('Y-m-d', time() + 86400) || $paidOn->format('Y-m-d') < gmdate('Y-m-d', time() - 60 * 86400)) {
            $errors['paid_on'] = 'Choose the day you made the transfer (within the last 60 days).';
        }
        $payer = mb_substr(trim(strip_tags((string) ($in['payer_name'] ?? ''))), 0, 120);
        if (mb_strlen($payer) < 3) {
            $errors['payer_name'] = 'Enter the name on the account the money came from.';
        }
        if ($errors === [] && $this->pending($schoolId) !== null) {
            $errors['amount'] = 'A payment is already waiting to be confirmed. You will be notified as soon as it is checked.';
        }
        if ($errors !== []) {
            return ['id' => null, 'errors' => $errors];
        }
        $students = self::billable($this->activeStudents($schoolId));
        $reference = (string) ($in['reference'] ?? '');
        if (!preg_match('/^ACBT-[A-Z0-9]{1,4}-[A-Z2-9]{4}$/', $reference)) {
            $reference = self::reference((string) $school['slug']);
        }
        $this->pdo()->prepare('INSERT INTO ' . $this->t('payments') . ' (school_id, plan_id, reference, method, students, amount_kobo, payer_name, paid_on, note, proof_path, status, submitted_by, submitted_at)
            VALUES (?, ?, ?, \'transfer\', ?, ?, ?, ?, ?, ?, \'pending\', ?, ?)')
            ->execute([$schoolId, (int) $plan['id'], $reference, $students, $amount, $payer, $paidOn->format('Y-m-d'),
                mb_substr(trim(strip_tags((string) ($in['note'] ?? ''))), 0, 255) ?: null, $proofPath, $userId, gmdate('Y-m-d H:i:s')]);
        $id = (int) $this->pdo()->lastInsertId();
        $this->audit->record('billing.submitted', 'Reported a transfer of ₦' . number_format(intdiv($amount, 100)) . ' for the ' . $plan['name'] . ' plan', 'payment', $id, schoolId: $schoolId);
        $this->notifyOwners('Payment to confirm', $school['name'] . ' reported ₦' . number_format(intdiv($amount, 100)) . ' (' . $reference . '). Check your bank and confirm.', '/console/payments');
        return ['id' => $id, 'errors' => []];
    }

    /** Owner confirms the money arrived: plan set, term extended, school unlocked, admins told. */
    public function approve(int $paymentId, int $ownerId, string $note = ''): array
    {
        return $this->database->transaction(function () use ($paymentId, $ownerId, $note): array {
            $pay = $this->payment($paymentId);
            if ($pay === null || $pay['status'] !== 'pending') {
                throw new RuntimeException('That payment is not waiting for confirmation.');
            }
            $school = $this->school((int) $pay['school_id']);
            $paidUntil = $school['status'] === 'trial' ? null : ($school['subscription_ends_at'] ?: null);
            [$start, $end] = $this->nextPeriod((int) $school['id'], $paidUntil);
            $this->pdo()->prepare('UPDATE ' . $this->t('payments') . ' SET status = \'approved\', period_start = ?, period_end = ?, reviewed_by = ?, reviewed_at = ?, review_note = ? WHERE id = ? AND status = \'pending\'')
                ->execute([$start, $end, $ownerId, gmdate('Y-m-d H:i:s'), mb_substr($note, 0, 255) ?: null, $paymentId]);
            $this->pdo()->prepare('UPDATE ' . $this->t('schools') . ' SET status = \'active\', suspend_reason = NULL, plan_id = ?, subscription_ends_at = ?, trial_ends_at = NULL, billing_reminded = NULL, updated_at = ? WHERE id = ?')
                ->execute([(int) $pay['plan_id'], $end, gmdate('Y-m-d H:i:s'), (int) $school['id']]);
            $this->audit->record('billing.approved', 'Confirmed payment ' . $pay['reference'] . ' · active until ' . $end, 'payment', $paymentId, schoolId: (int) $school['id']);
            $this->notifyAdmins((int) $school['id'], 'Payment confirmed', 'Thank you! Your ' . $pay['plan_name'] . ' plan is active until ' . date('j M Y', strtotime($end)) . '.', '/school/billing');
            return ['end' => $end, 'school' => $school['name']];
        });
    }

    public function reject(int $paymentId, int $ownerId, string $reason): void
    {
        $pay = $this->payment($paymentId);
        if ($pay === null || $pay['status'] !== 'pending') {
            throw new RuntimeException('That payment is not waiting for confirmation.');
        }
        $reason = mb_substr(trim(strip_tags($reason)), 0, 255);
        $this->pdo()->prepare('UPDATE ' . $this->t('payments') . ' SET status = \'rejected\', reviewed_by = ?, reviewed_at = ?, review_note = ? WHERE id = ? AND status = \'pending\'')
            ->execute([$ownerId, gmdate('Y-m-d H:i:s'), $reason ?: null, $paymentId]);
        $this->audit->record('billing.rejected', 'Could not confirm payment ' . $pay['reference'] . ($reason !== '' ? ': ' . $reason : ''), 'payment', $paymentId, schoolId: (int) $pay['school_id']);
        $this->notifyAdmins((int) $pay['school_id'], 'Payment not confirmed', 'We could not find your transfer ' . $pay['reference'] . ($reason !== '' ? ': ' . $reason : '.') . ' Please check and report it again.', '/school/billing');
    }

    /** @return array<string, mixed>|null */
    public function payment(int $id): ?array
    {
        $st = $this->pdo()->prepare('SELECT pay.*, p.name AS plan_name, s.name AS school_name, s.slug FROM ' . $this->t('payments') . ' pay
            JOIN ' . $this->t('plans') . ' p ON p.id = pay.plan_id JOIN ' . $this->t('schools') . ' s ON s.id = pay.school_id WHERE pay.id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array<string, mixed>|null the school's payment waiting for confirmation */
    public function pending(int $schoolId): ?array
    {
        try {
            $st = $this->pdo()->prepare('SELECT pay.*, p.name AS plan_name FROM ' . $this->t('payments') . ' pay JOIN ' . $this->t('plans') . ' p ON p.id = pay.plan_id WHERE pay.school_id = ? AND pay.status = \'pending\' ORDER BY pay.id DESC LIMIT 1');
            $st->execute([$schoolId]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    public function history(int $schoolId, int $limit = 20): array
    {
        try {
            $st = $this->pdo()->prepare('SELECT pay.*, p.name AS plan_name FROM ' . $this->t('payments') . ' pay JOIN ' . $this->t('plans') . ' p ON p.id = pay.plan_id WHERE pay.school_id = ? ORDER BY pay.id DESC LIMIT ' . max(1, $limit));
            $st->execute([$schoolId]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string, mixed>> for the owner: status 'pending' | 'all' */
    public function list(string $status, int $limit = 100): array
    {
        $where = $status === 'pending' ? ' WHERE pay.status = \'pending\'' : '';
        return $this->pdo()->query('SELECT pay.*, p.name AS plan_name, s.name AS school_name, s.slug FROM ' . $this->t('payments') . ' pay
            JOIN ' . $this->t('plans') . ' p ON p.id = pay.plan_id JOIN ' . $this->t('schools') . ' s ON s.id = pay.school_id' . $where . '
            ORDER BY pay.status = \'pending\' DESC, pay.submitted_at DESC LIMIT ' . max(1, $limit))->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{month:int, year:int, total:int, pending:int, pendingCount:int} kobo, from approved payments */
    public function revenue(): array
    {
        $sum = fn (string $where, array $params = []): int => (int) (function () use ($where, $params) {
            $st = $this->pdo()->prepare('SELECT COALESCE(SUM(amount_kobo), 0) FROM ' . $this->t('payments') . ' WHERE ' . $where);
            $st->execute($params);
            return $st->fetchColumn();
        })();
        return [
            'month' => $sum("status = 'approved' AND reviewed_at >= ?", [gmdate('Y-m-01 00:00:00')]),
            'year' => $sum("status = 'approved' AND reviewed_at >= ?", [gmdate('Y-01-01 00:00:00')]),
            'total' => $sum("status = 'approved'"),
            'pending' => $sum("status = 'pending'"),
            'pendingCount' => (int) $this->pdo()->query("SELECT COUNT(*) FROM " . $this->t('payments') . " WHERE status = 'pending'")->fetchColumn(),
        ];
    }

    // ---- Daily job: reminders, grace, lock ------------------------------------------------------

    /** @return array{reminded:int, locked:int} */
    public function daily(?string $today = null): array
    {
        if (!$this->available()) {
            return ['reminded' => 0, 'locked' => 0];
        }
        $today ??= gmdate('Y-m-d');
        $reminded = 0;
        $locked = 0;
        $rows = $this->pdo()->query("SELECT s.*, p.code AS plan_code, p.name AS plan_name FROM " . $this->t('schools') . " s LEFT JOIN " . $this->t('plans') . " p ON p.id = s.plan_id
            WHERE s.status IN ('trial', 'active') AND COALESCE(IF(s.status = 'trial', s.trial_ends_at, s.subscription_ends_at), '') <> ''")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $school) {
            $state = self::state($school, $today);
            $id = (int) $school['id'];
            $what = $school['status'] === 'trial' ? 'free trial' : $school['plan_name'] . ' plan';
            if ($state['state'] === 'due' && $today > $state['graceEnds']) {
                if ($this->examRunning($id)) {
                    continue; // never in the middle of an exam: try again tomorrow
                }
                $this->pdo()->prepare('UPDATE ' . $this->t('schools') . " SET status = 'suspended', suspend_reason = 'payment', updated_at = ? WHERE id = ? AND status IN ('trial', 'active')")
                    ->execute([gmdate('Y-m-d H:i:s'), $id]);
                $this->audit->record('billing.locked', 'Locked for payment: the ' . $what . ' ended on ' . $state['ends'], 'school', $id, schoolId: $id);
                $this->notifyAdmins($id, 'Your school is paused', 'Your ' . $what . ' has ended. Students and teachers can sign in again as soon as your payment is confirmed. Tap to pay.', '/school/billing');
                $locked++;
                continue;
            }
            $mark = null;
            if ($state['state'] === 'due') {
                $mark = 'due';
            } elseif ($state['days'] !== null) {
                foreach (self::REMIND_AT as $d) {
                    if ($state['days'] <= $d) {
                        $mark = (string) $d;
                    }
                }
            }
            if ($mark !== null && $mark !== (string) ($school['billing_reminded'] ?? '')) {
                $body = $mark === 'due'
                    ? 'Your ' . $what . ' ended on ' . date('j M', strtotime((string) $state['ends'])) . '. Everything keeps working until ' . date('j M', strtotime((string) $state['graceEnds'])) . '. Tap to pay and keep your school open.'
                    : 'Your ' . $what . ' ends in ' . $state['days'] . ' day' . ($state['days'] === 1 ? '' : 's') . ' (' . date('j M', strtotime((string) $state['ends'])) . '). Tap to choose a plan and pay.';
                $this->notifyAdmins($id, $mark === 'due' ? 'Payment due' : 'Plan ending soon', $body, '/school/billing');
                $this->pdo()->prepare('UPDATE ' . $this->t('schools') . ' SET billing_reminded = ? WHERE id = ?')->execute([$mark, $id]);
                $reminded++;
            }
        }
        return ['reminded' => $reminded, 'locked' => $locked];
    }

    private function examRunning(int $schoolId): bool
    {
        $st = $this->pdo()->prepare('SELECT 1 FROM ' . $this->t('school_exams') . " WHERE school_id = ? AND status = 'published' AND starts_at <= ? AND ends_at >= ? LIMIT 1");
        $now = gmdate('Y-m-d H:i:s');
        $st->execute([$schoolId, $now, $now]);
        return $st->fetchColumn() !== false;
    }

    private function notifyAdmins(int $schoolId, string $title, string $body, string $url): void
    {
        try {
            $st = $this->pdo()->prepare('SELECT id FROM ' . $this->t('users') . " WHERE school_id = ? AND role = 'school_admin' AND status = 'active'");
            $st->execute([$schoolId]);
            $this->push->notify(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), $schoolId, 'billing', mb_substr($title, 0, 120), mb_substr($body, 0, 240), $url);
        } catch (Throwable) {
            // a notification problem never blocks a payment
        }
    }

    private function notifyOwners(string $title, string $body, string $url): void
    {
        try {
            $ids = array_map('intval', $this->pdo()->query('SELECT id FROM ' . $this->t('users') . " WHERE role = 'owner' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN));
            $this->push->notify($ids, null, 'billing', mb_substr($title, 0, 120), mb_substr($body, 0, 240), $url);
        } catch (Throwable) {
        }
    }
}
