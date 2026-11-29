<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Services\ExamReminderService;
use ExamCore\Services\ExamRulesService;
use ExamCore\Services\StudentService;

/** Exam reminders: the evening before, 30 minutes before (CBT only), once per person, and only when the school wants them. */
final class ExamReminderTest extends TenantTestCase
{
    private int $admin;
    private int $classId;
    private int $termId;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['exam_reminders', 'notifications', 'school_exam_classes', 'school_exam_papers', 'school_exams'] as $table) {
            $pdo->exec('DELETE FROM `cbt_' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        date_default_timezone_set('Africa/Lagos');
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $this->termId = (int) $this->c->get(AcademicCalendar::class)->current($this->schoolA)['term']['id'];
        $service = $this->c->get(StudentService::class);
        foreach (['Elijah Okon', 'Ada Bello', 'Musa Danjuma'] as $name) {
            $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => $name, 'class_id' => $this->classId])['data']);
        }
    }

    /** A published Mathematics exam starting at $startsUtc. */
    private function exam(string $startsUtc, string $delivery = 'cbt'): int
    {
        $id = $this->c->get(SchoolExam::class)->save($this->schoolA, null, $this->admin, [
            'term_id' => $this->termId, 'title' => 'Mathematics 2nd CA', 'type' => 'ca', 'starts_at' => $startsUtc,
            'ends_at' => gmdate('Y-m-d H:i:s', strtotime($startsUtc . ' UTC') + 3600), 'duration_minutes' => 40, 'instructions' => null,
            'settings' => ['delivery' => $delivery],
        ], [['subject' => 'Mathematics', 'question_count' => 10, 'mode' => 'random', 'topics' => [], 'difficulty' => null]], [$this->classId]);
        $this->c->get(SchoolExam::class)->setStatus($this->schoolA, $id, 'published');
        return $id;
    }

    private function notes(): array
    {
        return $this->pdo()->query("SELECT n.title, n.body, u.name FROM cbt_notifications n JOIN cbt_users u ON u.id = n.user_id WHERE n.type = 'reminder' ORDER BY u.name")->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testTheEveningBeforeEveryStudentAndTheTeacherAreRemindedOnce(): void
    {
        // Exam tomorrow 10:00 Lagos (09:00 UTC); "now" is today 18:00 Lagos.
        $tomorrow = gmdate('Y-m-d', time() + 86400);
        $this->exam($tomorrow . ' 09:00:00');
        $now = strtotime($tomorrow . ' 09:00:00 UTC') - 15 * 3600;
        $reminders = $this->c->get(ExamReminderService::class);
        self::assertSame(4, $reminders->run(200, $now), '3 students + the teacher');
        $notes = array_column($this->notes(), null, 'name');
        self::assertSame('Hello Ada, exam tomorrow at 10:00 am', $notes['Ada Bello']['title']);
        self::assertStringContainsString('Mathematics 2nd CA (Mathematics) is tomorrow', $notes['Ada Bello']['body']);
        self::assertStringContainsString('at 10:00 am on the CBT (40 min)', $notes['Ada Bello']['body']);
        self::assertSame(1, count(array_filter($notes, static fn ($n) => str_contains($n['title'], 'your exam is tomorrow'))), 'One teacher reminder.');
        self::assertSame(0, $reminders->run(200, $now + 120), 'Nobody is reminded twice.');
    }

    public function testNothingIsSentTooEarlyAndBigClassesGoInBatches(): void
    {
        $tomorrow = gmdate('Y-m-d', time() + 86400);
        $this->exam($tomorrow . ' 09:00:00');
        $noon = strtotime($tomorrow . ' 09:00:00 UTC') - 21 * 3600; // yesterday 12:00 Lagos: before 17:00
        $reminders = $this->c->get(ExamReminderService::class);
        self::assertSame(0, $reminders->run(200, $noon));
        $evening = $noon + 6 * 3600;
        self::assertSame(2, $reminders->run(2, $evening), 'At most the limit per run');
        self::assertSame(2, $reminders->run(200, $evening + 120), 'The rest follow on the next run');
    }

    public function testThirtyMinutesBeforeForCbtOnlyAndTheSchoolCanTurnRemindersOff(): void
    {
        $start = gmdate('Y-m-d H:i:00', time() + 3 * 86400);
        $cbt = $this->exam($start);
        $paper = $this->exam($start, 'paper');
        $soon = strtotime($start . ' UTC') - 25 * 60;
        self::assertSame(['soon'], ExamReminderService::dueKinds(['starts_at' => $start, 'settings' => []], $soon));
        self::assertNotContains('soon', ExamReminderService::dueKinds(['starts_at' => $start, 'settings' => ['delivery' => 'paper']], $soon), 'No 30-minute reminder: paper tests happen in class.');
        self::assertGreaterThan(0, $cbt + $paper);
        $midnight = gmdate('Y-m-d', time() + 2 * 86400) . ' 23:00:00'; // a paper test day starts at 00:00 Lagos = 23:00 UTC the day before
        self::assertSame(['day', 'teacher'], ExamReminderService::dueKinds(['starts_at' => $midnight, 'settings' => ['delivery' => 'paper']], strtotime($midnight . ' UTC') - 1800),
            'A paper test is still reminded at 23:30 the night before.');

        $this->c->get(ExamRulesService::class)->save($this->schoolA, ['reminders' => false] + ExamRulesService::DEFAULTS);
        $fresh = new ExamReminderService($this->c->get(\ExamCore\Core\Database::class), $this->c->get(\ExamCore\Models\Notification::class),
            new ExamRulesService($this->c->get(\ExamCore\Core\Database::class), $this->c->get(\ExamCore\Services\PushService::class), $this->c->get(\ExamCore\Services\AuditService::class)));
        self::assertSame(0, $fresh->run(200, $soon), 'Switched off under Exam rules.');
        $this->c->get(ExamRulesService::class)->save($this->schoolA, ['reminders' => true] + ExamRulesService::DEFAULTS);
        $on = new ExamReminderService($this->c->get(\ExamCore\Core\Database::class), $this->c->get(\ExamCore\Models\Notification::class),
            new ExamRulesService($this->c->get(\ExamCore\Core\Database::class), $this->c->get(\ExamCore\Services\PushService::class), $this->c->get(\ExamCore\Services\AuditService::class)));
        $on->run(200, $soon);
        self::assertSame([[$cbt, 3]], array_map(static fn ($r) => [(int) $r[0], (int) $r[1]], $this->pdo()->query("SELECT exam_id, COUNT(*) FROM cbt_exam_reminders WHERE kind = 'soon' GROUP BY exam_id")->fetchAll(\PDO::FETCH_NUM)), '30-minute reminders: the CBT exam only, its 3 students.');
        self::assertContains('Mathematics 2nd CA starts in 30 minutes', array_column($this->notes(), 'title'));
    }
}
