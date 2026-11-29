<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\Student;
use ExamCore\Services\ReportDetailsService;
use ExamCore\Services\ResultService;
use ExamCore\Services\StudentService;

/** Report card details from the form teacher: attendance, behaviour/skills ratings, class teacher's comments. */
final class ReportDetailsTest extends TenantTestCase
{
    private int $admin;
    private int $classId;
    private int $termId;
    private int $ada;
    private int $bayo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('DELETE FROM `cbt_report_remarks`');
        $this->admin = (int) $this->pdo()->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $this->termId = (int) $this->c->get(AcademicCalendar::class)->current($this->schoolA)['term']['id'];
        $service = $this->c->get(StudentService::class);
        $this->ada = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Ada Report', 'class_id' => $this->classId])['data'])['user_id'];
        $this->bayo = (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => 'Bayo Report', 'class_id' => $this->classId])['data'])['user_id'];
    }

    private function details(): ReportDetailsService
    {
        return $this->c->get(ReportDetailsService::class);
    }

    private function card(): array
    {
        $school = $this->pdo()->query("SELECT * FROM cbt_schools WHERE id = {$this->schoolA}")->fetch(\PDO::FETCH_ASSOC);
        $student = $this->c->get(Student::class)->find($this->schoolA, $this->ada);
        $term = $this->c->get(ResultService::class)->term($this->schoolA, $this->termId);
        return $this->c->get(ResultService::class)->card($school, $student, $term, false);
    }

    public function testTraitListsHaveSensibleDefaultsAndAreCleaned(): void
    {
        $defaults = ReportDetailsService::traits([]);
        self::assertSame('Punctuality', $defaults['affective'][0]['label']);
        self::assertSame('handwriting', $defaults['psychomotor'][0]['key']);
        $parsed = ReportDetailsService::parseTraits("Neatness\n\n  neatness \nSelf-control, <b>Honesty</b>\n" . implode("\n", range(1, 20)));
        self::assertSame(['Neatness', 'Self-control', 'Honesty'], array_slice(array_column($parsed, 'label'), 0, 3), 'Duplicates and tags are dropped.');
        self::assertSame('self_control', $parsed[1]['key']);
        self::assertCount(ReportDetailsService::MAX_TRAITS, $parsed);
    }

    public function testAttendanceIsCheckedAndPrintedOnTheReportCard(): void
    {
        $names = [$this->ada => 'Ada', $this->bayo => 'Bayo'];
        $bad = ReportDetailsService::checkAttendance('120', [$this->ada => '121', $this->bayo => 'ten'], [$this->ada, $this->bayo], $names);
        self::assertSame(['p' . $this->ada, 'p' . $this->bayo], array_keys($bad['errors']));
        self::assertStringContainsString('more than the 120 times', $bad['errors']['p' . $this->ada]);

        $ok = ReportDetailsService::checkAttendance('120', [$this->ada => '110', $this->bayo => ''], [$this->ada, $this->bayo], $names);
        self::assertSame([], $ok['errors']);
        $this->details()->saveAttendance($this->schoolA, $this->termId, $ok['opened'], $ok['present'], $this->admin);
        $card = $this->card();
        self::assertSame(110, $card['details']['present']);
        self::assertSame(120, $card['details']['opened']);
    }

    public function testRatingsOfOneGroupKeepTheOtherGroupAndBlankClears(): void
    {
        $traits = ReportDetailsService::traits([]);
        $names = [$this->ada => 'Ada'];
        $aff = ReportDetailsService::checkRatings([$this->ada => ['punctuality' => '5', 'neatness' => '4']], $traits['affective'], [$this->ada], $names);
        $this->details()->saveRatings($this->schoolA, $this->termId, $aff['ratings'], $this->admin);
        $psy = ReportDetailsService::checkRatings([$this->ada => ['handwriting' => '3']], $traits['psychomotor'], [$this->ada], $names);
        $this->details()->saveRatings($this->schoolA, $this->termId, $psy['ratings'], $this->admin);
        self::assertSame(['punctuality' => 5, 'neatness' => 4, 'handwriting' => 3], $this->card()['details']['ratings']);

        $clear = ReportDetailsService::checkRatings([$this->ada => ['punctuality' => '5', 'neatness' => '']], $traits['affective'], [$this->ada], $names);
        $this->details()->saveRatings($this->schoolA, $this->termId, $clear['ratings'], $this->admin);
        self::assertSame(['punctuality' => 5, 'handwriting' => 3], $this->card()['details']['ratings']);

        $wrong = ReportDetailsService::checkRatings([$this->ada => ['punctuality' => '7']], $traits['affective'], [$this->ada], $names);
        self::assertSame(['r' . $this->ada . '_punctuality'], array_keys($wrong['errors']));
    }

    public function testTheFormTeachersCommentLeavesThePrincipalsCommentAlone(): void
    {
        $results = $this->c->get(ResultService::class);
        $results->saveRemarks($this->schoolA, $this->termId, $this->ada, null, 'Promoted. Well done.', $this->admin);
        $this->details()->saveTeacherComments($this->schoolA, $this->termId, [$this->ada => 'A hard-working pupil.'], $this->admin);
        self::assertSame(['teacher_comment' => 'A hard-working pupil.', 'principal_comment' => 'Promoted. Well done.'], $results->remarks($this->termId, $this->ada));
    }

    public function testAClosedTermKeepsTheRatingNamesItWasIssuedWith(): void
    {
        $results = $this->c->get(ResultService::class);
        $results->saveSettings($this->schoolA, ['traits' => ['affective' => [['label' => 'Punctuality']], 'psychomotor' => []]] + ResultService::DEFAULT_SETTINGS);
        self::assertTrue($results->freezeTerm($this->schoolA, $this->termId));
        $results->saveSettings($this->schoolA, ['traits' => ['affective' => [['label' => 'Tidiness']], 'psychomotor' => []], 'template' => 'classic'] + ResultService::DEFAULT_SETTINGS);
        $fresh = $this->c->get(ResultService::class);
        $card = (new \ReflectionClass($fresh))->newInstanceArgs([$this->c->get(\ExamCore\Core\Database::class), $this->c->get(\ExamCore\Models\GradingScale::class)])
            ->card($this->pdo()->query("SELECT * FROM cbt_schools WHERE id = {$this->schoolA}")->fetch(\PDO::FETCH_ASSOC),
                $this->c->get(Student::class)->find($this->schoolA, $this->ada), $results->term($this->schoolA, $this->termId), false);
        self::assertSame(['Punctuality'], array_column($card['traits']['affective'], 'label'));
        self::assertSame('classic', $card['template'], 'The look follows today’s choice.');
    }
}
