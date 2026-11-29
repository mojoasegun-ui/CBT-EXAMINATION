<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Core\Database;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Services\AnswerKeyService;
use ExamCore\Services\PaperService;
use ExamCore\Services\ResultService;
use ExamCore\Services\SittingService;
use ExamCore\Services\StudentService;

/** The school's own assessment columns (1st CA, 2nd CA, Exam…) on term results and report cards. */
final class AssessmentSchemeTest extends TenantTestCase
{
    private const EXAM_TABLES = ['exam_snapshots', 'exam_sitting_events', 'exam_sitting_items', 'exam_sittings', 'school_exam_versions', 'school_exam_questions', 'school_exam_classes', 'school_exam_papers', 'school_exams'];
    private const SCHEME = [['key' => 'ca1', 'label' => '1st CA', 'max' => 10, 'exam' => false], ['key' => 'ca2', 'label' => '2nd CA', 'max' => 10, 'exam' => false], ['key' => 'exam', 'label' => 'Exam', 'max' => 80, 'exam' => true]];

    private int $admin;
    private int $classId;
    private int $termId;
    private int $ada;
    private int $day = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::EXAM_TABLES as $table) {
            $pdo->exec('DELETE FROM `cbt_' . $table . '`');
        }
        $pdo->exec('DELETE FROM `cbt_bank_questions` WHERE school_id IS NOT NULL');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->c->set(SittingService::class, static fn ($s) => new SittingService($s->get(Database::class), $s->get(SchoolExam::class), $s->get(\ExamCore\Models\ExamSitting::class)));
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $this->termId = (int) $this->c->get(AcademicCalendar::class)->current($this->schoolA)['term']['id'];
        $service = $this->c->get(StudentService::class);
        $this->ada = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Ada Scheme', 'class_id' => $this->classId])['data'])['user_id'];
    }

    /** A 5-question paper test of the given type/column, scanned for Ada with $right correct answers. */
    private function test(string $type, ?string $component, int $right): void
    {
        $this->day++;
        $id = $this->c->get(AnswerKeyService::class)->save($this->schoolA, null, $this->admin, [
            'term_id' => $this->termId, 'title' => $type . ' ' . $this->day, 'type' => $type,
            'starts_at' => gmdate('Y-m-d 00:00:00', time() - (40 - $this->day) * 86400), 'ends_at' => gmdate('Y-m-d 23:00:00', time() - (40 - $this->day) * 86400),
            'duration_minutes' => 60, 'instructions' => null, 'settings' => ['result_release' => 'instant', 'pass_mark' => 50, 'theory_max' => 0, 'theory' => '', 'component' => (string) $component],
        ], 'Mathematics', 5, ['A' => 'AAAAA'], [$this->classId])['id'];
        $answers = [];
        for ($n = 1; $n <= 5; $n++) {
            $answers[$n] = $n <= $right ? 'A' : 'B';
        }
        $exam = $this->c->get(SchoolExam::class)->find($this->schoolA, $id);
        $this->c->get(PaperService::class)->recordScan($this->schoolA, $exam, $this->ada, 'A', $answers, null, null, $this->admin, false);
    }

    private function maths(array $settings): array
    {
        $sheet = $this->c->get(ResultService::class)->classSheet($this->schoolA, $this->classId, $this->termId, $settings + ResultService::DEFAULT_SETTINGS, false);
        $row = array_values(array_filter($sheet['students'], fn ($s) => (int) $s['id'] === $this->ada))[0];
        return $row['subjects']['Mathematics'];
    }

    public function testEachTestFillsItsOwnColumnScaledToTheColumnsMarks(): void
    {
        $this->test('test', 'ca1', 4);  // 80% of 10 = 8
        $this->test('ca', 'ca2', 3);    // 60% of 10 = 6
        $this->test('exam', null, 5);   // untagged terminal exam -> Exam column: 100% of 80 = 80
        $m = $this->maths(['components' => self::SCHEME]);
        self::assertSame(['ca1' => 8.0, 'ca2' => 6.0, 'exam' => 80.0], $m['parts']);
        self::assertSame(94.0, $m['total']);
    }

    public function testSeveralTestsInOneColumnFollowTheSchoolsRule(): void
    {
        $this->test('test', 'ca1', 4);  // 80%, earlier
        $this->test('test', 'ca1', 2);  // 40%, later
        self::assertSame(6.0, $this->maths(['components' => self::SCHEME, 'combine' => 'average'])['parts']['ca1']);
        self::assertSame(8.0, $this->maths(['components' => self::SCHEME, 'combine' => 'best'])['parts']['ca1']);
        self::assertSame(4.0, $this->maths(['components' => self::SCHEME, 'combine' => 'latest'])['parts']['ca1']);
        self::assertNull($this->maths(['components' => self::SCHEME])['parts']['exam'], 'No exam written yet: the column is empty, not zero.');
    }

    public function testSchoolsWithoutASchemeKeepTheOriginalWeighting(): void
    {
        $this->test('test', null, 4);   // CA 80%
        $this->test('exam', null, 3);   // Exam 60%
        $m = $this->maths([]);
        self::assertArrayNotHasKey('parts', $m);
        self::assertSame(80.0, $m['ca']);
        self::assertSame(60.0, $m['exam']);
        self::assertSame(68.0, $m['total'], '80 × 40% + 60 × 60%, exactly as before.');
    }

    public function testATermClosedBeforeSchemesExistedNeverChangesItsReportCards(): void
    {
        $this->test('test', 'ca1', 4);
        $this->test('exam', null, 3);
        $old = json_encode(['bands' => [], 'settings' => ['ca_weight' => 40, 'exam_weight' => 60, 'principal_name' => '', 'next_term_begins' => '', 'show_position' => true]]);
        $this->pdo()->prepare('UPDATE cbt_terms SET snapshot = ?, frozen_at = ? WHERE id = ?')->execute([$old, gmdate('Y-m-d H:i:s'), $this->termId]);
        $m = $this->maths(['components' => self::SCHEME]); // the school adopted a scheme later
        self::assertArrayNotHasKey('parts', $m, 'The closed term stays on CA/Exam.');
        self::assertSame(68.0, $m['total']);
    }

    public function testFreezingATermKeepsItsScheme(): void
    {
        $results = $this->c->get(ResultService::class);
        $results->saveSettings($this->schoolA, ['components' => self::SCHEME, 'combine' => 'best'] + ResultService::DEFAULT_SETTINGS);
        self::assertTrue($results->freezeTerm($this->schoolA, $this->termId));
        $frozen = $results->frozenRules($this->termId);
        self::assertSame(self::SCHEME, $frozen['settings']['components']);
        self::assertSame('best', $frozen['settings']['combine']);
    }

    public function testTheSchemeMustAddUpTo100AndKeepsItsKeys(): void
    {
        [$ok, $error] = ResultService::validateComponents([['label' => '1st CA', 'max' => 15, 'key' => 'ca1'], ['label' => '2nd CA', 'max' => 15], ['label' => 'Exam', 'max' => 70]]);
        self::assertNull($error);
        self::assertSame(['ca1', '2nd_ca', 'exam'], array_column($ok, 'key'), 'An existing key is kept so tagged tests stay tagged after a rename.');
        self::assertSame([false, false, true], array_column($ok, 'exam'), 'The last column is the exam unless marked otherwise.');
        self::assertSame('The columns add up to 90; they must add up to 100.', ResultService::validateComponents([['label' => 'CA', 'max' => 20], ['label' => 'Exam', 'max' => 70]])[1]);
        self::assertSame('ca1', ResultService::componentFor(['component' => 'ca1'], 'exam', $ok), 'A tag wins over the type.');
        self::assertSame('exam', ResultService::componentFor([], 'exam', $ok));
        self::assertSame('ca1', ResultService::componentFor(['component' => 'gone'], 'test', $ok), 'A removed column falls back to the first CA.');
    }
}
