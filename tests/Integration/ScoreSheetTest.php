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
use ExamCore\Services\ScoreSheetService;
use ExamCore\Services\SittingService;
use ExamCore\Services\StudentService;

/** Score sheet: typed marks fill the columns without CBT results and count on the report card; CBT columns stay locked. */
final class ScoreSheetTest extends TenantTestCase
{
    private const EXAM_TABLES = ['score_entries', 'exam_snapshots', 'exam_sitting_events', 'exam_sitting_items', 'exam_sittings', 'school_exam_versions', 'school_exam_questions', 'school_exam_classes', 'school_exam_papers', 'school_exams'];
    private const SCHEME = ['components' => [['key' => 'ca1', 'label' => '1st CA', 'max' => 15, 'exam' => false], ['key' => 'ca2', 'label' => '2nd CA', 'max' => 15, 'exam' => false], ['key' => 'exam', 'label' => 'Exam', 'max' => 70, 'exam' => true]]];

    private int $admin;
    private int $classId;
    private int $termId;
    private int $ada;
    private int $bayo;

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
        $this->ada = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Ada Sheet', 'class_id' => $this->classId])['data'])['user_id'];
        $this->bayo = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Bayo Sheet', 'class_id' => $this->classId])['data'])['user_id'];
    }

    private function sheets(): ScoreSheetService
    {
        return $this->c->get(ScoreSheetService::class);
    }

    private function grid(array $settings): array
    {
        return $this->sheets()->grid($this->schoolA, $this->classId, $this->termId, 'Mathematics', $settings + ResultService::DEFAULT_SETTINGS);
    }

    /** Check and store typed marks; returns the check result. */
    private function type(array $settings, array $input, bool $blankKeeps = false): array
    {
        $check = ScoreSheetService::check($this->grid($settings), $input, $blankKeeps);
        if ($check['errors'] === []) {
            $this->sheets()->apply($this->schoolA, $this->termId, $this->classId, 'Mathematics', $check['changes'], $this->admin);
        }
        return $check;
    }

    /** A 5-question paper test tagged to the 2nd CA, scanned for Ada with $right correct. */
    private function cbtTest(int $right): void
    {
        $id = $this->c->get(AnswerKeyService::class)->save($this->schoolA, null, $this->admin, [
            'term_id' => $this->termId, 'title' => 'CBT 2nd CA', 'type' => 'test',
            'starts_at' => gmdate('Y-m-d 00:00:00', time() - 5 * 86400), 'ends_at' => gmdate('Y-m-d 23:00:00', time() - 5 * 86400),
            'duration_minutes' => 60, 'instructions' => null, 'settings' => ['result_release' => 'instant', 'pass_mark' => 50, 'theory_max' => 0, 'theory' => '', 'component' => 'ca2'],
        ], 'Mathematics', 5, ['A' => 'AAAAA'], [$this->classId])['id'];
        $answers = [];
        for ($n = 1; $n <= 5; $n++) {
            $answers[$n] = $n <= $right ? 'A' : 'B';
        }
        $exam = $this->c->get(SchoolExam::class)->find($this->schoolA, $id);
        $this->c->get(PaperService::class)->recordScan($this->schoolA, $exam, $this->ada, 'A', $answers, null, null, $this->admin, false);
    }

    private function card(array $settings, int $student): array
    {
        $sheet = $this->c->get(ResultService::class)->classSheet($this->schoolA, $this->classId, $this->termId, $settings + ResultService::DEFAULT_SETTINGS, false);
        return array_values(array_filter($sheet['students'], static fn ($s) => (int) $s['id'] === $student))[0]['subjects']['Mathematics'];
    }

    public function testTypedScoresMakeTheReportCardWithoutAnyCbt(): void
    {
        $check = $this->type(self::SCHEME, [$this->ada => ['ca1' => '12', 'ca2' => '13,5', 'exam' => '60'], $this->bayo => ['ca1' => '9', 'ca2' => '', 'exam' => '']]);
        self::assertSame([], $check['errors']);
        $m = $this->card(self::SCHEME, $this->ada);
        self::assertSame(['ca1' => 12.0, 'ca2' => 13.5, 'exam' => 60.0], $m['parts'], 'A comma is read as a decimal point.');
        self::assertSame(85.5, $m['total']);
        self::assertSame(9.0, $this->card(self::SCHEME, $this->bayo)['total']);
        $row = $this->grid(self::SCHEME)['students'][0];
        self::assertSame(85.5, $row['total'], 'The sheet shows the same total as the report card.');
    }

    public function testACbtColumnIsLockedAndAlwaysWins(): void
    {
        $this->type(self::SCHEME, [$this->ada => ['ca2' => '5']]); // typed before the CBT test happened
        $this->cbtTest(4);                                            // 80% of 15 = 12
        $cell = $this->grid(self::SCHEME)['students'][0]['cells']['ca2'];
        self::assertTrue($cell['locked']);
        self::assertSame(12.0, $cell['value']);
        self::assertSame(12.0, $this->card(self::SCHEME, $this->ada)['parts']['ca2'], 'The CBT result is used, not the typed 5.');
        $check = ScoreSheetService::check($this->grid(self::SCHEME), [$this->ada => ['ca2' => '15']]);
        self::assertSame([], $check['changes'], 'A typed mark for a CBT column is ignored.');
        self::assertSame(1, $check['skipped']);
    }

    public function testWrongMarksAreRefusedAndBlankClears(): void
    {
        $check = $this->type(self::SCHEME, [$this->ada => ['ca1' => '16', 'exam' => 'abc']]);
        self::assertSame(['s' . $this->ada . '_ca1', 's' . $this->ada . '_exam'], array_keys($check['errors']));
        self::assertStringContainsString('is more than 15', $check['errors']['s' . $this->ada . '_ca1']);
        self::assertNull($this->grid(self::SCHEME)['students'][0]['cells']['ca1']['value'], 'Nothing is saved when anything is wrong.');

        $this->type(self::SCHEME, [$this->ada => ['ca1' => '10']]);
        $this->type(self::SCHEME, [$this->ada => ['ca1' => '']], true);
        self::assertSame(10.0, $this->grid(self::SCHEME)['students'][0]['cells']['ca1']['value'], 'An empty Excel cell keeps the score.');
        $this->type(self::SCHEME, [$this->ada => ['ca1' => '']]);
        self::assertNull($this->grid(self::SCHEME)['students'][0]['cells']['ca1']['value'], 'Emptying a box on the sheet clears it.');
    }

    public function testSchoolsOnTheSimpleSplitTypeCaAndExamOutOfTheirWeights(): void
    {
        $grid = $this->grid([]);
        self::assertSame([['ca', 40], ['exam', 60]], array_map(static fn ($c) => [$c['key'], $c['max']], $grid['columns']));
        $this->type([], [$this->ada => ['ca' => '30', 'exam' => '45']]);
        $m = $this->card([], $this->ada);
        self::assertSame(75.0, $m['ca'], '30 of 40 = 75%.');
        self::assertSame(75.0, $m['exam']);
        self::assertSame(75.0, $m['total']);
    }

    public function testAnExcelSheetIsReadByAdmissionNumberAndHeading(): void
    {
        $grid = $this->grid(self::SCHEME);
        [$header, $rows] = ScoreSheetService::sheetRows($grid);
        self::assertSame(['Admission No', 'Name', '1st CA (15)', '2nd CA (15)', 'Exam (70)'], $header);
        $admAda = $grid['students'][0]['admission_no'];
        $read = ScoreSheetService::readSheet($grid, [
            ['Admission No', 'Name', '2nd CA (15)', 'EXAM'],
            [strtolower($admAda), 'Ada', '11', '50'],
            ['NOPE/1', 'Stranger', '3', '4'],
            ['', '', '', ''],
        ]);
        self::assertSame([$this->ada => ['ca2' => '11', 'exam' => '50']], $read['input']);
        self::assertSame(['Row 3: admission number NOPE/1 is not in this class.'], $read['problems']);
        self::assertNotSame([], ScoreSheetService::readSheet($grid, [['Foo', 'Bar'], ['1', '2']])['problems'], 'A sheet without headings is refused.');
    }
}
