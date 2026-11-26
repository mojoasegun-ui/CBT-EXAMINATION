<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\SchoolSignup;
use ExamCore\Models\User;
use ExamCore\Services\Auth\PasswordPolicy;
use ExamCore\Services\SchoolRegistrationService;

/** Get started: nothing exists until the emailed link is confirmed; then a trial school with its administrator does. */
final class SchoolRegistrationTest extends TenantTestCase
{
    private SchoolRegistrationService $registration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('TRUNCATE TABLE cbt_school_signups');
        $this->registration = $this->c->get(SchoolRegistrationService::class);
    }

    private function good(array $over = []): array
    {
        return $over + ['school_name' => 'Hilltop Academy', 'admin_name' => 'Ngozi Adeyemi', 'email' => 'Ngozi@Hilltop.test', 'phone' => '0803 123 4567', 'state' => 'Lagos', 'password' => 'Blue-River-2027', 'accept' => '1'];
    }

    private function begin(array $over = [], ?string $ip = '10.0.0.1'): string
    {
        [$clean, $errors] = $this->registration->validate($this->good($over));
        self::assertSame([], $errors);
        $result = $this->registration->start($clean, $this->good($over)['password'], $ip);
        self::assertTrue($result['ok'], $result['message']);
        self::assertSame(1, preg_match('#/get-started/confirm/([a-f0-9]{64})$#', (string) $result['url'], $m), 'The emailed link carries a 64-character token.');
        return $m[1];
    }

    private function schoolCount(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM cbt_schools')->fetchColumn();
    }

    public function testTheFormIsValidatedAndTheMessagesAreHelpful(): void
    {
        [, $errors] = $this->registration->validate(['school_name' => 'A', 'admin_name' => '', 'email' => 'nope', 'phone' => '12', 'state' => 'Narnia', 'password' => 'short', 'accept' => '']);
        self::assertSame(['school_name', 'admin_name', 'email', 'phone', 'state', 'password', 'accept'], array_keys($errors));
        [, $weak] = $this->registration->validate($this->good(['password' => 'password123']));
        self::assertArrayHasKey('password', $weak, 'Common passwords are refused.');
        [, $personal] = $this->registration->validate($this->good(['password' => 'Ngozi-2027-xyz']));
        self::assertArrayHasKey('password', $personal, 'A password containing the person\'s name is refused.');
        [$clean, $ok] = $this->registration->validate($this->good());
        self::assertSame([], $ok);
        self::assertSame('ngozi@hilltop.test', $clean['email']);
        self::assertSame('08031234567', $clean['phone']);
    }

    public function testStartingCreatesNoSchoolAndNeverStoresThePassword(): void
    {
        $before = $this->schoolCount();
        $this->begin();
        self::assertSame($before, $this->schoolCount(), 'No school until the link is confirmed.');
        $row = $this->pdo()->query('SELECT * FROM cbt_school_signups')->fetch(\PDO::FETCH_ASSOC);
        self::assertStringNotContainsString('Blue-River-2027', json_encode($row));
        self::assertTrue(password_verify('Blue-River-2027', (string) $row['password_hash']));
        self::assertSame(64, strlen((string) $row['token_hash']));
    }

    public function testConfirmingCreatesATrialSchoolWhoseAdminCanSignInWithTheirOwnPassword(): void
    {
        $token = $this->begin();
        self::assertSame('Hilltop Academy', $this->registration->peek($token)['school_name']);
        $result = $this->registration->confirm($token);
        self::assertTrue($result['ok'], $result['message']);

        $school = $this->pdo()->query("SELECT * FROM cbt_schools WHERE id = {$result['school_id']}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('trial', $school['status']);
        self::assertSame('hilltop-academy', $school['slug']);
        self::assertNotNull($school['trial_ends_at']);
        $admin = $this->pdo()->query("SELECT * FROM cbt_users WHERE school_id = {$result['school_id']}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('school_admin', $admin['role']);
        self::assertSame('active', $admin['status']);
        self::assertSame(0, (int) $admin['must_change_password'], 'They keep the password they chose.');
        self::assertTrue(password_verify('Blue-River-2027', (string) $admin['password_hash']));
        self::assertSame(User::normalizeEmail('ngozi@hilltop.test'), $admin['email']);
        self::assertGreaterThan(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_school_classes WHERE school_id = {$result['school_id']}")->fetchColumn(), 'Day-one classes are set up.');
        self::assertNull($this->registration->peek($token), 'The link is used up.');
        self::assertSame('', (string) $this->pdo()->query('SELECT password_hash FROM cbt_school_signups')->fetchColumn(), 'The stored password hash is erased after use.');
    }

    public function testALinkWorksOnceAndExpires(): void
    {
        $token = $this->begin();
        self::assertTrue($this->registration->confirm($token)['ok']);
        $count = $this->schoolCount();
        self::assertFalse($this->registration->confirm($token)['ok'], 'A second click creates nothing.');
        self::assertSame($count, $this->schoolCount());

        $second = $this->begin(['school_name' => 'Second School', 'email' => 'two@second.test']);
        $this->pdo()->exec("UPDATE cbt_school_signups SET expires_at = '2000-01-01 00:00:00' WHERE token_hash = '" . SchoolSignup::hashToken($second) . "'");
        self::assertFalse($this->registration->confirm($second)['ok'], 'An expired link is refused.');
        self::assertFalse($this->registration->confirm(str_repeat('z', 64))['ok']);
        self::assertFalse($this->registration->confirm("x' OR '1'='1")['ok']);
    }

    public function testWebAddressesAreUniqueAndReservedOnesAreAvoided(): void
    {
        $a = $this->registration->confirm($this->begin(['email' => 'a@x.test']));
        $b = $this->registration->confirm($this->begin(['email' => 'b@x.test']));
        $slugs = $this->pdo()->query("SELECT slug FROM cbt_schools WHERE id IN ({$a['school_id']}, {$b['school_id']}) ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['hilltop-academy', 'hilltop-academy-2'], $slugs);
        $reserved = $this->registration->slugFor('Console');
        self::assertNotSame('console', $reserved);
        self::assertStringStartsWith('school-', $reserved);
    }

    public function testAnOpenSignUpReservesItsWebAddress(): void
    {
        $this->begin(['email' => 'first@x.test']);
        $this->begin(['email' => 'second@x.test'], '10.0.0.2');
        $slugs = $this->pdo()->query('SELECT slug FROM cbt_school_signups ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['hilltop-academy', 'hilltop-academy-2'], $slugs);
    }

    public function testFloodingIsLimitedPerEmailAndPerNetworkAddress(): void
    {
        for ($i = 0; $i < SchoolRegistrationService::MAX_PER_EMAIL_PER_HOUR; $i++) {
            $this->begin(['school_name' => 'Flood School ' . $i]);
        }
        [$clean] = $this->registration->validate($this->good(['school_name' => 'One Too Many']));
        self::assertFalse($this->registration->start($clean, 'Blue-River-2027', '10.0.0.1')['ok'], 'The same email is limited.');

        $this->pdo()->exec('TRUNCATE TABLE cbt_school_signups');
        for ($i = 0; $i < SchoolRegistrationService::MAX_PER_IP_PER_DAY; $i++) {
            $this->begin(['school_name' => 'Net School ' . $i, 'email' => "n{$i}@x.test"], '10.9.9.9');
        }
        [$clean2] = $this->registration->validate($this->good(['email' => 'late@x.test']));
        self::assertFalse($this->registration->start($clean2, 'Blue-River-2027', '10.9.9.9')['ok'], 'The same network address is limited.');
    }

    public function testConfirmingOneSchoolNeverTouchesAnother(): void
    {
        $bBefore = (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_users WHERE school_id = {$this->schoolB}")->fetchColumn();
        $new = $this->registration->confirm($this->begin());
        self::assertNotSame($this->schoolA, $new['school_id']);
        self::assertSame($bBefore, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_users WHERE school_id = {$this->schoolB}")->fetchColumn());
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_users WHERE school_id = {$new['school_id']} AND email IN ('ada@alpha.test', 'bola@beta.test')")->fetchColumn());
        self::assertTrue(PasswordPolicy::validate('Blue-River-2027') === null);
    }

    public function testSendingTheLinkAgainGivesANewOneAndKillsTheOldOne(): void
    {
        $old = $this->begin();
        $url = $this->registration->resend('NGOZI@hilltop.test', '10.0.0.1');
        self::assertNotNull($url);
        self::assertSame(1, preg_match('#/confirm/([a-f0-9]{64})$#', $url, $m));
        self::assertNotSame($old, $m[1]);
        self::assertNull($this->registration->peek($old), 'The earlier link no longer works.');
        self::assertSame('Hilltop Academy', $this->registration->peek($m[1])['school_name']);
        self::assertTrue($this->registration->confirm($m[1])['ok'], 'The new link creates the school.');
        self::assertNull($this->registration->resend('nobody@nowhere.test', '10.0.0.1'), 'Nothing to resend: says nothing.');
    }

    public function testOldSignUpsArePurged(): void
    {
        $this->begin();
        $this->pdo()->exec("UPDATE cbt_school_signups SET expires_at = '2000-01-01 00:00:00'");
        self::assertSame(1, $this->c->get(SchoolSignup::class)->purge());
    }
}
