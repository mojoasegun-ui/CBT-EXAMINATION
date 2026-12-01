<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Core\Database;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\Department;
use ExamCore\Models\ExamSitting;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Models\Student;
use ExamCore\Services\ExamReminderService;
use ExamCore\Services\SittingService;
use ExamCore\Services\StudentService;

/** An exam can be for some departments only (e.g. SS 3 Science): only those students see it, start it, are listed and reminded. */
final class ExamDepartmentsTest extends TenantTestCase
{
    private int $admin;
    private int $classId;
    private int $science;
    private int $commercial;
    private int $sci;
    private int $com;
    private int $none;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['exam_reminders', 'notifications', 'exam_sittings', 'school_exam_classes', 'school_exam_papers', 'school_exams'] as $t) {
            $pdo->exec('DELETE FROM `cbt_' . $t . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $pdo->exec("UPDATE cbt_school_classes SET department_id = NULL WHERE id = {$this->classId}");
        $depts = $this->c->get(Department::class);
        $this->science = $depts->create($this->schoolA, 'Science Dept Test', null, null);
        $this->commercial = $depts->create($this->schoolA, 'Commercial Dept Test', null, null);
        $service = $this->c->get(StudentService::class);
        $make = fn (string $name, ?int $dept): int => (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => $name, 'class_id' => $this->classId, 'department_id' => $dept])['data'])['user_id'];
        $this->sci = $make('Sola Science', $this->science);
        $this->com = $make('Cole Commercial', $this->commercial);
        $this->none = $make('Nkem Nodept', null);
    }

    private function exam(array $departments): array
    {
        $term = (int) $this->c->get(AcademicCalendar::class)->current($this->schoolA)['term']['id'];
        $exams = $this->c->get(SchoolExam::class);
        $id = $exams->save($this->schoolA, null, $this->admin, ['term_id' => $term, 'title' => 'SS 3 Physics', 'type' => 'test',
            'starts_at' => gmdate('Y-m-d H:i:s', time() + 20 * 3600), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 22 * 3600), 'duration_minutes' => 40,
            'instructions' => null, 'settings' => ['delivery' => 'cbt', 'departments' => $departments]],
            [['subject' => 'Physics', 'mode' => 'random', 'question_count' => 5, 'topics' => [], 'difficulty' => null]], [$this->classId]);
        $exams->setStatus($this->schoolA, $id, 'published');
        return $exams->find($this->schoolA, $id);
    }

    private function student(int $id): array
    {
        return $this->c->get(Student::class)->find($this->schoolA, $id);
    }

    public function testOnlyTheChosenDepartmentSeesAndCanStartTheExam(): void
    {
        $exam = $this->exam([$this->science]);
        $sitting = $this->c->get(SittingService::class);
        self::assertNotNull($sitting->examFor($this->schoolA, (int) $exam['id'], $this->student($this->sci)));
        self::assertNull($sitting->examFor($this->schoolA, (int) $exam['id'], $this->student($this->com)), 'Commercial students cannot open the Science paper.');
        self::assertNull($sitting->examFor($this->schoolA, (int) $exam['id'], $this->student($this->none)), 'No department: not included in a department-only exam.');

        $list = fn (int $id): array => array_column($this->c->get(SchoolExam::class)->forClass($this->schoolA, $this->classId, $this->student($id)['department_id'] !== null ? (int) $this->student($id)['department_id'] : null, null), 'id');
        self::assertSame([(int) $exam['id']], array_map('intval', $list($this->sci)));
        self::assertSame([], $list($this->com));
    }

    public function testRosterAndRemindersFollowTheDepartmentsAndAClassDepartmentCounts(): void
    {
        $exam = $this->exam([$this->science]);
        $names = fn (): array => array_column($this->c->get(ExamSitting::class)->roster($this->schoolA, (int) $exam['id'], SchoolExam::departments($exam)), 'name');
        self::assertSame(['Sola Science'], $names());

        // The class itself is Science: a student without their own department now counts as Science; a Commercial student still does not.
        $this->pdo()->exec("UPDATE cbt_school_classes SET department_id = {$this->science} WHERE id = {$this->classId}");
        self::assertSame(['Nkem Nodept', 'Sola Science'], $names());

        $evening = (new \DateTimeImmutable('@' . strtotime($exam['starts_at'] . ' UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('-1 day')->setTime(18, 0)->getTimestamp();
        $this->c->get(ExamReminderService::class)->run(200, max($evening, time()));
        $reminded = $this->pdo()->query("SELECT u.name FROM cbt_exam_reminders r JOIN cbt_users u ON u.id = r.user_id WHERE r.kind = 'day' ORDER BY u.name")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['Nkem Nodept', 'Sola Science'], $reminded);
    }

    public function testAnExamForEveryoneIsUnchanged(): void
    {
        $exam = $this->exam([]);
        self::assertSame([], SchoolExam::departments($exam));
        self::assertCount(3, $this->c->get(ExamSitting::class)->roster($this->schoolA, (int) $exam['id'], SchoolExam::departments($exam)));
        self::assertNotNull($this->c->get(SittingService::class)->examFor($this->schoolA, (int) $exam['id'], $this->student($this->com)));
    }
}
