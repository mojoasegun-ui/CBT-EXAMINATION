<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\Enrolment;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SessionSubjects;
use ExamCore\Services\SessionRolloverService;
use ExamCore\Services\StudentService;

/** Ending a school year and starting the next: checks, history, subjects and isolation between schools. */
final class SessionRolloverTest extends TenantTestCase
{
    private SessionRolloverService $rollover;
    private AcademicCalendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rollover = $this->c->get(SessionRolloverService::class);
        $this->calendar = $this->c->get(AcademicCalendar::class);
    }

    private function addStudent(int $schoolId, string $name): void
    {
        $classId = (int) $this->c->get(SchoolClass::class)->all($schoolId)[0]['id'];
        $service = $this->c->get(StudentService::class);
        $service->create($schoolId, $service->validate($schoolId, ['name' => $name, 'class_id' => $classId])['data']);
        $this->c->get(Enrolment::class)->sync($schoolId);
    }

    private function outcomes(int $schoolId): array
    {
        $rows = $this->pdo()->query("SELECT s.name, en.outcome FROM cbt_student_enrolments en JOIN cbt_academic_sessions s ON s.id = en.session_id WHERE en.school_id = {$schoolId} ORDER BY s.starts_on")->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): string => $r['name'] . ':' . $r['outcome'], $rows);
    }

    public function testThePreviewSuggestsNextYearAndChangesNothing(): void
    {
        $plan = $this->rollover->preview($this->schoolA);
        $current = $this->calendar->current($this->schoolA)['session'];
        $start = (int) substr((string) $current['name'], 0, 4) + 1;
        self::assertSame($start . '/' . ($start + 1), $plan['next_name']);
        self::assertFalse($plan['blocked']);
        $firstTerm = $this->calendar->termsOf($this->schoolA, (int) $current['id'])[0];
        self::assertSame(date('Y-m-d', strtotime($firstTerm['starts_on'] . ' +1 year')), $plan['dates'][1][0], 'Dates move forward one year.');
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_academic_sessions WHERE school_id = {$this->schoolA}")->fetchColumn(), 'A preview creates nothing.');
    }

    public function testRolloverClosesTheOldYearStartsTheNextAndKeepsExactlyOneCurrent(): void
    {
        $old = $this->calendar->current($this->schoolA)['session'];
        $classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $subjectId = (int) $this->pdo()->query("SELECT id FROM cbt_school_subjects WHERE school_id = {$this->schoolA} ORDER BY id LIMIT 1")->fetchColumn();
        $this->pdo()->exec("INSERT IGNORE INTO cbt_class_subjects (school_id, class_id, subject_id) VALUES ({$this->schoolA}, {$classId}, {$subjectId})");

        $result = $this->rollover->run($this->schoolA, []);
        self::assertTrue($result['ok'], $result['message']);

        $after = $this->calendar->current($this->schoolA);
        self::assertNotSame((int) $old['id'], (int) $after['session']['id']);
        self::assertSame($result['session'], $after['session']['name']);
        self::assertSame(1, (int) $after['term']['position'], 'The new First Term is current.');
        self::assertSame('active', $after['term']['status']);

        $oldNow = $this->pdo()->query("SELECT status FROM cbt_academic_sessions WHERE id = {$old['id']}")->fetchColumn();
        self::assertSame('closed', $oldNow);
        $closedTerms = (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_terms WHERE session_id = {$old['id']} AND status = 'closed' AND snapshot IS NOT NULL")->fetchColumn();
        self::assertSame(3, $closedTerms, 'Every old term is closed with its grading rules saved.');
        foreach (['terms', 'academic_sessions'] as $table) {
            self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_{$table} WHERE school_id = {$this->schoolA} AND is_current = 1")->fetchColumn());
        }

        $kept = $this->c->get(SessionSubjects::class)->forSession($this->schoolA, (int) $old['id'], $classId);
        self::assertContains($subjectId, array_map('intval', array_column($kept, 'subject_id')), 'The subjects the class took are saved against the old year.');
        self::assertCount(count(array_unique(array_column($kept, 'subject_id'))), $kept, 'Each subject is saved once.');
        self::assertNotContains('', array_column($kept, 'subject_name'), 'With names, so history survives later renames.');
    }

    public function testStudentsWithoutAnOutcomeBlockTheRolloverUnlessForcedAndThenRepeat(): void
    {
        $this->addStudent($this->schoolA, 'Adaeze Okafor');
        $plan = $this->rollover->preview($this->schoolA);
        self::assertTrue($plan['blocked']);

        $refused = $this->rollover->run($this->schoolA, []);
        self::assertFalse($refused['ok']);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_academic_sessions WHERE school_id = {$this->schoolA}")->fetchColumn(), 'Nothing was created.');

        $forced = $this->rollover->run($this->schoolA, [], true);
        self::assertTrue($forced['ok']);
        $out = $this->outcomes($this->schoolA);
        self::assertCount(2, $out);
        self::assertStringEndsWith(':repeated', $out[0], 'The old year records them as repeating.');
        self::assertStringEndsWith(':in_progress', $out[1], 'The new year opens a record for them.');
    }

    public function testAPromotionBeforeRolloverClearsTheBlock(): void
    {
        $this->addStudent($this->schoolA, 'Chidi Eze');
        $classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
        $this->c->get(Enrolment::class)->closeCurrent($this->schoolA, [$classId => 'graduate']);
        self::assertFalse($this->rollover->preview($this->schoolA)['blocked']);
        self::assertTrue($this->rollover->run($this->schoolA, [])['ok']);
        self::assertStringContainsString('graduated', $this->outcomes($this->schoolA)[0], 'The promotion outcome is kept, not overwritten.');
    }

    public function testBadDatesAreRefusedBeforeAnythingChanges(): void
    {
        $bad = [1 => ['2027-09-08', '2027-12-18'], 2 => ['2027-12-10', '2028-04-10'], 3 => ['2028-04-27', '2028-07-24']];
        $result = $this->rollover->run($this->schoolA, $bad);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('must start after', $result['message']);
        self::assertSame('open', (string) $this->pdo()->query("SELECT status FROM cbt_academic_sessions WHERE school_id = {$this->schoolA}")->fetchColumn());
    }

    public function testRollingOverOneSchoolNeverTouchesAnother(): void
    {
        $bBefore = $this->calendar->current($this->schoolB);
        $this->rollover->run($this->schoolA, []);
        $bAfter = $this->calendar->current($this->schoolB);
        self::assertSame($bBefore['session']['id'], $bAfter['session']['id']);
        self::assertSame($bBefore['term']['id'], $bAfter['term']['id']);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_academic_sessions WHERE school_id = {$this->schoolB}")->fetchColumn());
        self::assertSame(0, $this->c->get(SessionSubjects::class)->count($this->schoolB, (int) $bBefore['session']['id']));
        self::assertSame('open', (string) $this->pdo()->query("SELECT status FROM cbt_academic_sessions WHERE school_id = {$this->schoolB}")->fetchColumn());
    }
}
