<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Core\Container;
use ExamCore\Core\Crypto;
use ExamCore\Core\Database;
use ExamCore\Core\Database\Migrator;
use ExamCore\Core\Environment;
use ExamCore\Core\ImageUpload;
use ExamCore\Core\Logger;
use ExamCore\Core\Session;
use ExamCore\Services\SchoolService;
use ExamCore\Services\SchoolSetupService;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Shared setup for tests that need two real schools in a throwaway database (DB_TEST_DATABASE, default "<DB_DATABASE>_test",
 * built from the migrations). Every test starts from empty tables with School A (Alpha College) and School B (Beta Academy).
 */
abstract class TenantTestCase extends TestCase
{
    /** Tables emptied before every test, children first. */
    private const RESET = ['school_signups', 'school_holidays', 'session_class_subjects', 'promotion_decisions', 'student_enrolments', 'import_batches', 'grading_scales', 'staff_profiles', 'student_profiles', 'class_subjects', 'school_subjects', 'school_classes', 'departments', 'terms', 'academic_sessions', 'audit_logs', 'users', 'schools'];

    protected static ?Database $database = null;
    protected static string $dir = '';
    protected Container $c;
    protected int $schoolA;
    protected int $schoolB;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        Environment::load($root . '/.env');
        $base = require $root . '/config/database.php';
        $name = env('DB_TEST_DATABASE') ?: ($base['database'] !== '' ? $base['database'] . '_test' : '');
        if (!preg_match('/^[A-Za-z0-9_]+_test$/', $name)) {
            return; // never run against anything that is not clearly a test database
        }
        try {
            $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $base['host'], $base['port']), $base['username'], $base['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            self::$database = new Database(['database' => $name] + $base);
            (new Migrator(self::$database, $root . '/database/migrations'))->migrate();
        } catch (Throwable) {
            self::$database = null;
        }
        self::$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'examcore-it-' . bin2hex(random_bytes(4));
        @mkdir(self::$dir, 0700, true);
    }

    protected function setUp(): void
    {
        if (self::$database === null) {
            self::markTestSkipped('Test database is not reachable.');
        }
        $pdo = self::$database->connection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::RESET as $table) {
            $pdo->exec('TRUNCATE TABLE `cbt_' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $c = new Container();
        $c->instance(Database::class, self::$database);
        $c->instance(Logger::class, new Logger(self::$dir . '/test.log'));
        $c->instance(Session::class, new Session(['session' => ['name' => 'examcore_it', 'lifetime' => 600]], self::$dir));
        $c->set(Crypto::class, static fn (): Crypto => new Crypto(Crypto::generateKey()));
        $c->set(ImageUpload::class, static fn (): ImageUpload => new ImageUpload(self::$dir));
        $c->set(\ExamCore\Services\Auth\TwoFactorService::class, static fn (Container $s) => new \ExamCore\Services\Auth\TwoFactorService(
            $s->get(\ExamCore\Models\User::class), $s->get(Session::class), $s->get(Crypto::class), 'ExamCore', 'test-key'));
        $c->set(SchoolService::class, static fn (Container $s): SchoolService => new SchoolService(
            $s->get(Database::class), $s->get(\ExamCore\Models\School::class), $s->get(\ExamCore\Models\Plan::class), $s->get(\ExamCore\Models\User::class),
            $s->get(\ExamCore\Services\AuditService::class), self::$dir, $s->get(SchoolSetupService::class)));
        $c->set(\ExamCore\Core\Mail\Mailer::class, static fn (): \ExamCore\Core\Mail\Mailer => new \ExamCore\Core\Mail\Mailer(['enabled' => false])); // tests never send email
        $c->set(\ExamCore\Services\EmailService::class, static fn (Container $s): \ExamCore\Services\EmailService => new \ExamCore\Services\EmailService($s->get(\ExamCore\Core\Mail\Mailer::class), 'ExamCore'));
        $this->c = $c;

        $plan = (int) $pdo->query("SELECT id FROM cbt_plans WHERE code = 'basic'")->fetchColumn();
        $this->schoolA = $c->get(SchoolService::class)->create(['name' => 'Alpha College', 'slug' => 'alpha-college', 'plan_id' => $plan, 'admin_name' => 'Ada Admin', 'admin_email' => 'ada@alpha.test', 'short_name' => 'ALC'])['school_id'];
        $this->schoolB = $c->get(SchoolService::class)->create(['name' => 'Beta Academy', 'slug' => 'beta-academy', 'plan_id' => $plan, 'admin_name' => 'Bola Admin', 'admin_email' => 'bola@beta.test'])['school_id'];
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir(self::$dir);
    }

    protected function pdo(): PDO
    {
        return self::$database->connection();
    }
}
