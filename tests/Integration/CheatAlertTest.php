<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Services\CheatAlertService;
use ExamCore\Services\StudentService;

/** At the 2nd warning the school admins and the exam's teacher get one cheating alert, with what happened; never twice. */
final class CheatAlertTest extends TenantTestCase
{
    public function testAlertOnceAtTheThresholdWithDetails(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['notifications', 'exam_sitting_events', 'exam_sittings', 'school_exam_classes', 'school_exam_papers', 'school_exams'] as $t) {
            $pdo->exec('DELETE FROM `cbt_' . $t . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $service = $this->c->get(StudentService::class);
        $student = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Tunde Tester', 'class_id' => $classId])['data'])['user_id'];
        $term = (int) $this->c->get(AcademicCalendar::class)->current($this->schoolA)['term']['id'];
        $exams = $this->c->get(SchoolExam::class);
        $id = $exams->save($this->schoolA, null, $admin, ['term_id' => $term, 'title' => 'JSS Maths Alert', 'type' => 'test',
            'starts_at' => gmdate('Y-m-d H:i:s', time() - 600), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 3600), 'duration_minutes' => 40,
            'instructions' => null, 'settings' => ['delivery' => 'cbt']],
            [['subject' => 'Maths', 'mode' => 'random', 'question_count' => 5, 'topics' => [], 'difficulty' => null]], [$classId]);
        $exam = $exams->find($this->schoolA, $id);
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO cbt_exam_sittings (school_id, exam_id, student_id, status, started_at, deadline_at, warnings, created_at, updated_at) VALUES (?, ?, ?, 'in_progress', ?, ?, 1, ?, ?)")
            ->execute([$this->schoolA, $id, $student, $now, gmdate('Y-m-d H:i:s', time() + 2400), $now, $now]);
        $sitting = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cbt_exam_sitting_events (sitting_id, type, detail, created_at) VALUES (?, 'focus_lost', NULL, ?), (?, 'no_face', NULL, ?)")->execute([$sitting, $now, $sitting, $now]);

        $alerts = $this->c->get(CheatAlertService::class);
        self::assertFalse($alerts->check($exam, $sitting), 'One warning: no alert yet.');
        $pdo->exec("UPDATE cbt_exam_sittings SET warnings = 2 WHERE id = {$sitting}");
        self::assertTrue($alerts->check($exam, $sitting));
        self::assertFalse($alerts->check($exam, $sitting), 'Only one alert per sitting.');

        $note = $pdo->query("SELECT * FROM cbt_notifications WHERE user_id = {$admin} AND type = 'cheat'")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(1, $note);
        self::assertStringContainsString('Tunde Tester', $note[0]['title']);
        self::assertStringContainsString('left the exam app', $note[0]['body']);
        self::assertStringContainsString('no face on camera', $note[0]['body']);
        self::assertSame('/school/exams/' . $id . '/sittings/' . $sitting, $note[0]['url']);
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM cbt_notifications WHERE user_id = {$student}")->fetchColumn(), 'The student is not told.');
    }
}
