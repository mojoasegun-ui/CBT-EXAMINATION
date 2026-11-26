<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\AcademicCalendar;
use PDOException;

/** One current term per school, closing and reopening terms, date checks and holidays, with two schools side by side. */
final class TermLifecycleTest extends TenantTestCase
{
    private AcademicCalendar $calendar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calendar = $this->c->get(AcademicCalendar::class);
    }

    /** @return array<int, array<string, mixed>> terms of the school's first session by position */
    private function terms(int $schoolId): array
    {
        $out = [];
        foreach ($this->calendar->sessions($schoolId)[0]['terms'] as $t) {
            $out[(int) $t['position']] = $t;
        }
        return $out;
    }

    private function currentCount(int $schoolId, string $table): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_{$table} WHERE school_id = {$schoolId} AND is_current = 1")->fetchColumn();
    }

    public function testMovingForwardClosesTheTermWeLeaveAndKeepsExactlyOneCurrent(): void
    {
        $t = $this->terms($this->schoolA);
        $first = (int) $this->calendar->current($this->schoolA)['term']['id'];
        $result = $this->calendar->activate($this->schoolA, (int) $t[2]['id']);
        self::assertTrue($result['ok']);
        self::assertSame($first, $result['left']);
        self::assertSame(1, $this->currentCount($this->schoolA, 'terms'));
        self::assertSame(1, $this->currentCount($this->schoolA, 'academic_sessions'));
        $after = $this->terms($this->schoolA);
        self::assertSame('closed', $after[1]['status']);
        self::assertSame('active', $after[2]['status']);
        self::assertSame('planned', $after[3]['status']);
    }

    public function testTheDatabaseItselfRefusesASecondCurrentTerm(): void
    {
        $t = $this->terms($this->schoolA);
        $this->expectException(PDOException::class);
        $this->pdo()->exec('UPDATE cbt_terms SET is_current = 1 WHERE id = ' . (int) $t[3]['id']);
    }

    public function testGoingBackNeedsConfirmationAndMarksTheLeftTermPlanned(): void
    {
        $t = $this->terms($this->schoolA);
        $this->calendar->activate($this->schoolA, (int) $t[2]['id']);
        $refused = $this->calendar->activate($this->schoolA, (int) $t[1]['id']);
        self::assertFalse($refused['ok'], 'A closed or earlier term is not reopened without confirmation.');
        self::assertSame(2, (int) $this->calendar->current($this->schoolA)['term']['position']);

        $ok = $this->calendar->activate($this->schoolA, (int) $t[1]['id'], true);
        self::assertTrue($ok['ok']);
        self::assertTrue($ok['reopened']);
        $after = $this->terms($this->schoolA);
        self::assertSame('active', $after[1]['status']);
        self::assertSame('planned', $after[2]['status']);
        self::assertSame(1, $this->currentCount($this->schoolA, 'terms'));
    }

    public function testClosingATermLocksItUntilReopened(): void
    {
        $current = $this->calendar->current($this->schoolA)['term'];
        $id = (int) $current['id'];
        self::assertTrue($this->calendar->isOpen($this->schoolA, $id));
        self::assertTrue($this->calendar->closeTerm($this->schoolA, $id, 1));
        self::assertFalse($this->calendar->isOpen($this->schoolA, $id));
        self::assertFalse($this->calendar->closeTerm($this->schoolA, $id, 1), 'Only an active term can be closed.');
        self::assertSame(1, $this->currentCount($this->schoolA, 'terms'), 'A closed term can stay the current pointer.');
        self::assertNotNull($this->calendar->datesError($this->schoolA, $id, '2026-09-01', '2026-12-01'));

        self::assertTrue($this->calendar->activate($this->schoolA, $id, true)['ok']);
        self::assertTrue($this->calendar->isOpen($this->schoolA, $id));
        self::assertTrue($this->calendar->isOpen($this->schoolA, null), 'A school with no term is never locked.');
    }

    public function testDatesMustNotOverlapOrRunBackwards(): void
    {
        $t = $this->terms($this->schoolA);
        $id2 = (int) $t[2]['id'];
        self::assertNull($this->calendar->datesError($this->schoolA, $id2, $t[2]['starts_on'], $t[2]['ends_on']));
        self::assertStringContainsString('before it starts', (string) $this->calendar->datesError($this->schoolA, $id2, '2027-03-01', '2027-02-01'));
        self::assertStringContainsString('overlap', (string) $this->calendar->datesError($this->schoolA, $id2, $t[1]['starts_on'], '2027-02-01'));
        self::assertNotNull($this->calendar->datesError($this->schoolA, $id2, '2027-02-01', null), 'Both dates or neither.');
        self::assertNull($this->calendar->datesError($this->schoolA, $id2, null, null));
    }

    public function testSchoolsCannotTouchEachOthersTermsOrHolidays(): void
    {
        $aTerm = (int) $this->terms($this->schoolA)[3]['id'];
        $bBefore = (int) $this->calendar->current($this->schoolB)['term']['id'];

        self::assertFalse($this->calendar->activate($this->schoolB, $aTerm, true)['ok'], 'School B cannot activate School A\'s term.');
        self::assertFalse($this->calendar->closeTerm($this->schoolB, $aTerm, 1));
        self::assertSame($bBefore, (int) $this->calendar->current($this->schoolB)['term']['id']);
        self::assertSame(1, (int) $this->calendar->current($this->schoolA)['term']['position']);

        $holiday = $this->calendar->addHoliday($this->schoolA, 'Easter break', '2027-03-26', '2027-04-05', $aTerm);
        self::assertSame([], $this->calendar->holidays($this->schoolB));
        self::assertSame(0, $this->calendar->deleteHoliday($this->schoolB, $holiday), 'School B cannot delete it.');
        self::assertNotNull($this->calendar->holidayOn($this->schoolA, '2027-03-30'));
        self::assertNull($this->calendar->holidayOn($this->schoolB, '2027-03-30'));

        $this->calendar->addHoliday($this->schoolB, 'Beta break', '2027-05-01', '2027-05-03', $aTerm);
        $linked = $this->pdo()->query("SELECT term_id FROM cbt_school_holidays WHERE school_id = {$this->schoolB}")->fetchColumn();
        self::assertNull($linked, 'A holiday is never linked to another school\'s term.');
        self::assertSame(1, $this->calendar->deleteHoliday($this->schoolA, $holiday));
    }
}
