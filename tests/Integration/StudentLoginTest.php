<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\SchoolClass;
use ExamCore\Services\Auth\AuthService;
use ExamCore\Services\Auth\PasswordPolicy;
use ExamCore\Services\StudentService;

/** Students sign in with admission number + password; the school code is optional and only asked for when two schools share a number. */
final class StudentLoginTest extends TenantTestCase
{
    private const PASSWORD = 'Test-Only-Pass-9'; // aremu-allow-secret (test-only value)

    private function student(int $schoolId, string $name, string $admission): int
    {
        $svc = $this->c->get(StudentService::class);
        $class = (int) $this->c->get(SchoolClass::class)->all($schoolId)[0]['id'];
        $v = $svc->validate($schoolId, ['name' => $name, 'class_id' => $class, 'admission_no' => $admission]);
        self::assertSame([], $v['errors'] ?? []);
        $id = (int) $svc->create($schoolId, $v['data'])['user_id'];
        $this->pdo()->prepare('UPDATE cbt_users SET password_hash = ?, must_change_password = 0 WHERE id = ?')->execute([PasswordPolicy::hash(self::PASSWORD), $id]);
        return $id;
    }

    public function testAdmissionNumberAloneSignsInWhenItIsUnique(): void
    {
        $this->student($this->schoolA, 'Solo Student', 'ZZ/UNIQUE/001');
        $auth = $this->c->get(AuthService::class);
        self::assertSame('ok', $auth->attemptStudent('', 'zz/unique/001', self::PASSWORD, '127.0.0.1')['status']);
        self::assertSame('invalid', $auth->attemptStudent('', 'ZZ/UNIQUE/001', 'wrong-password', '127.0.0.1')['status']);
        self::assertSame('invalid', $auth->attemptStudent('', 'NO/SUCH/999', self::PASSWORD, '127.0.0.1')['status'], 'An unknown number looks the same as a wrong password.');
    }

    public function testSharedNumberAsksForTheSchoolCodeOnlyWhenThePasswordFitsBoth(): void
    {
        $this->student($this->schoolA, 'Twin A', 'ZZ/SHARED/001');
        $this->student($this->schoolB, 'Twin B', 'ZZ/SHARED/001');
        $auth = $this->c->get(AuthService::class);
        self::assertSame('need_school', $auth->attemptStudent('', 'ZZ/SHARED/001', self::PASSWORD, '127.0.0.1')['status']);
        self::assertSame('invalid', $auth->attemptStudent('', 'ZZ/SHARED/001', 'wrong-password', '127.0.0.1')['status'], 'A wrong password never reveals that the number exists twice.');
    }
}
