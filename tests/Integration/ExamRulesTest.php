<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Models\User;
use ExamCore\Services\ExamRulesService;

/** Exam rules: approvals for teachers' exams and questions, and the notifications they send. */
final class ExamRulesTest extends TenantTestCase
{
    private ExamRulesService $rules;
    private int $admin;
    private int $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['notifications', 'school_exam_classes', 'school_exam_papers', 'school_exams'] as $table) {
            $pdo->exec('DELETE FROM `cbt_' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->rules = $this->c->get(ExamRulesService::class);
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->teacher = $this->c->get(User::class)->create(['school_id' => $this->schoolA, 'role' => User::ROLE_TEACHER, 'name' => 'Mrs Ade', 'email' => 'ade@alpha.test', 'password_hash' => 'x']);
    }

    private function exam(string $title = 'JSS 2 Maths 1st CA'): array
    {
        $exams = $this->c->get(SchoolExam::class);
        $class = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $id = $exams->save($this->schoolA, null, $this->teacher, ['term_id' => null, 'title' => $title, 'type' => 'test', 'starts_at' => gmdate('Y-m-d H:i:s', time() + 86400),
            'ends_at' => gmdate('Y-m-d H:i:s', time() + 90000), 'duration_minutes' => 40, 'instructions' => null, 'settings' => SchoolExam::DEFAULT_SETTINGS],
            [['subject' => 'Mathematics', 'mode' => 'random', 'question_count' => 10, 'topics' => [], 'difficulty' => '']], [$class]);
        return $exams->find($this->schoolA, $id);
    }

    public function testDefaultsKeepTodaysBehaviour(): void
    {
        self::assertSame(['exam_approval' => false, 'question_review' => true, 'reminders' => true], $this->rules->rules($this->schoolA));
        self::assertFalse($this->rules->examNeedsApproval($this->schoolA, User::ROLE_TEACHER), 'Teachers publish their own exams, as before.');
        self::assertFalse($this->rules->canPublishQuestions($this->schoolA, User::ROLE_TEACHER), 'Teachers\' questions are reviewed, as before.');
        self::assertTrue($this->rules->canPublishQuestions($this->schoolA, User::ROLE_SCHOOL_ADMIN));
    }

    public function testSwitchesApplyPerSchoolAndNeverToAdmins(): void
    {
        $this->rules->save($this->schoolA, ['exam_approval' => true, 'question_review' => false]);
        $fresh = $this->c->get(ExamRulesService::class); // read back from the database, not the cache
        self::assertTrue($fresh->examNeedsApproval($this->schoolA, User::ROLE_TEACHER));
        self::assertFalse($fresh->examNeedsApproval($this->schoolA, User::ROLE_SCHOOL_ADMIN), 'Admins never wait for themselves.');
        self::assertTrue($fresh->canPublishQuestions($this->schoolA, User::ROLE_TEACHER));
        self::assertSame(ExamRulesService::DEFAULTS, $fresh->rules($this->schoolB), 'Another school is untouched.');
    }

    public function testAnApprovalRequestIsRecordedListedAndTheAdminIsNotified(): void
    {
        $exam = $this->exam();
        $this->rules->requestApproval($this->schoolA, $exam, $this->teacher, 'Mrs Ade');
        $request = $this->rules->requestOf((int) $exam['id']);
        self::assertNotNull($request['requested_at']);
        self::assertSame('Mrs Ade', $request['requester']);
        self::assertSame([(int) $exam['id']], array_map('intval', array_column($this->rules->pending($this->schoolA), 'id')));
        self::assertSame([], $this->rules->pending($this->schoolB));
        $note = $this->pdo()->query("SELECT user_id, title, body, url FROM cbt_notifications WHERE type = 'approval'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame($this->admin, (int) $note['user_id']);
        self::assertStringContainsString('Mrs Ade wants to publish', $note['body']);
        self::assertSame('/school/exams/' . $exam['id'], $note['url']);

        $this->rules->clearRequest($this->schoolA, (int) $exam['id'], 'Add 5 more questions');
        self::assertNull($this->rules->requestOf((int) $exam['id'])['requested_at']);
        self::assertSame('Add 5 more questions', $this->rules->requestOf((int) $exam['id'])['note']);
        self::assertSame([], $this->rules->pending($this->schoolA));
    }

    public function testLongExamNamesStillNotify(): void
    {
        $exam = $this->exam(str_repeat('Very long exam name ', 8));
        $this->rules->requestApproval($this->schoolA, $exam, $this->teacher, 'Mrs Ade');
        $body = (string) $this->pdo()->query("SELECT body FROM cbt_notifications WHERE type = 'approval'")->fetchColumn();
        self::assertNotSame('', $body);
        self::assertLessThanOrEqual(240, mb_strlen($body));
    }
}
