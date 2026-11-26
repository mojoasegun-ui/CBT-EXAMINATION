<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Models\SchoolClass;
use ExamCore\Services\PromotionService;
use ExamCore\Services\SessionRolloverService;
use ExamCore\Services\StudentService;

/** Draft, review, apply and undo, with the history it leaves and the isolation between schools. */
final class PromotionTest extends TenantTestCase
{
    private PromotionService $promotion;
    /** @var array<string, int> class name => id for School A */
    private array $class = [];
    /** @var array<string, int> student label => id */
    private array $student = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->promotion = $this->c->get(PromotionService::class);
        foreach ($this->c->get(SchoolClass::class)->all($this->schoolA) as $c) {
            $this->class[$c['name']] = (int) $c['id'];
        }
        $this->student = [
            'ada' => $this->enrol($this->schoolA, 'Ada Pass', 'JSS 1 A'),
            'bayo' => $this->enrol($this->schoolA, 'Bayo Fail', 'JSS 1 A'),
            'chi' => $this->enrol($this->schoolA, 'Chi Final', 'SS 3 A'),
        ];
        $this->c->get(\ExamCore\Models\Enrolment::class)->sync($this->schoolA);
    }

    private function enrol(int $schoolId, string $name, string $className): int
    {
        $classId = 0;
        foreach ($this->c->get(SchoolClass::class)->all($schoolId) as $c) {
            if ($c['name'] === $className) {
                $classId = (int) $c['id'];
            }
        }
        $service = $this->c->get(StudentService::class);
        $service->create($schoolId, $service->validate($schoolId, ['name' => $name, 'class_id' => $classId])['data']);
        return (int) $this->pdo()->query('SELECT u.id FROM cbt_users u JOIN cbt_student_profiles sp ON sp.user_id = u.id WHERE u.school_id = ' . $schoolId . " AND u.name = '" . addslashes($name) . "'")->fetchColumn();
    }

    private function profile(int $studentId): array
    {
        return $this->pdo()->query("SELECT class_id, status FROM cbt_student_profiles WHERE user_id = {$studentId}")->fetch(\PDO::FETCH_ASSOC);
    }

    private function outcome(int $studentId): string
    {
        return (string) $this->pdo()->query("SELECT outcome FROM cbt_student_enrolments WHERE student_id = {$studentId} ORDER BY id LIMIT 1")->fetchColumn();
    }

    private function draftAll(): void
    {
        $j = $this->promotion->save($this->schoolA, 1, $this->class['JSS 1 A'], [$this->student['ada'] => 'promote', $this->student['bayo'] => 'repeat'], [$this->student['ada'] => $this->class['JSS 2 A']]);
        self::assertSame([], $j['errors']);
        $s = $this->promotion->save($this->schoolA, 1, $this->class['SS 3 A'], [$this->student['chi'] => 'graduate'], []);
        self::assertSame([], $s['errors']);
    }

    public function testTheSuggestionFollowsThePassMark(): void
    {
        self::assertSame('promote', PromotionService::suggest(72.5, false, 40));
        self::assertSame('repeat', PromotionService::suggest(31.0, false, 40));
        self::assertSame('graduate', PromotionService::suggest(55.0, true, 40));
        self::assertSame('repeat', PromotionService::suggest(39.99, true, 40), 'A failing final-class student repeats.');
        self::assertSame('promote', PromotionService::suggest(null, false, 40), 'No results: promote, the teacher can overrule.');
        self::assertSame('promote', PromotionService::suggest(40.0, false, 40), 'Exactly the pass mark passes.');
    }

    public function testTheRosterPrefillsTheNextClassAndTheFinalClassGraduates(): void
    {
        $jss = $this->promotion->roster($this->schoolA, $this->class['JSS 1 A'], 40);
        self::assertSame($this->class['JSS 2 A'], $jss['next_id']);
        self::assertFalse($jss['is_final']);
        self::assertCount(2, $jss['students']);
        self::assertSame('promote', $jss['students'][0]['decision']);
        $ss3 = $this->promotion->roster($this->schoolA, $this->class['SS 3 A'], 40);
        self::assertTrue($ss3['is_final']);
        self::assertSame('graduate', $ss3['students'][0]['decision']);
    }

    public function testBadDecisionsAreRefusedAndNothingIsSavedForThem(): void
    {
        $r = $this->promotion->save($this->schoolA, 1, $this->class['JSS 1 A'], [$this->student['ada'] => 'graduate', $this->student['bayo'] => 'fly'], []);
        self::assertSame(0, $r['saved']);
        self::assertCount(2, $r['errors']);
        $lower = $this->promotion->save($this->schoolA, 1, $this->class['SS 3 A'], [$this->student['chi'] => 'promote'], [$this->student['chi'] => $this->class['JSS 1 A']]);
        self::assertSame(0, $lower['saved'], 'A student cannot be "promoted" to a lower class.');
    }

    public function testNothingMovesUntilApplied(): void
    {
        $this->draftAll();
        self::assertSame($this->class['JSS 1 A'], (int) $this->profile($this->student['ada'])['class_id']);
        self::assertSame('in_progress', $this->outcome($this->student['ada']));
        self::assertSame(['promote' => 1, 'repeat' => 1, 'graduate' => 1, 'applied' => 0, 'pending' => 3], $this->promotion->overview($this->schoolA)['totals']);
    }

    public function testApplyMovesStudentsRecordsHistoryAndCannotRunTwice(): void
    {
        $this->draftAll();
        $result = $this->promotion->apply($this->schoolA);
        self::assertTrue($result['ok'], $result['message']);
        self::assertSame(['promote' => 1, 'repeat' => 1, 'graduate' => 1], $result['counts']);

        self::assertSame($this->class['JSS 2 A'], (int) $this->profile($this->student['ada'])['class_id']);
        self::assertSame($this->class['JSS 1 A'], (int) $this->profile($this->student['bayo'])['class_id'], 'A repeater stays.');
        self::assertSame('graduated', $this->profile($this->student['chi'])['status']);
        self::assertSame('promoted', $this->outcome($this->student['ada']));
        self::assertSame('repeated', $this->outcome($this->student['bayo']));
        self::assertSame('graduated', $this->outcome($this->student['chi']));
        $old = $this->pdo()->query("SELECT class_name FROM cbt_student_enrolments WHERE student_id = {$this->student['ada']} ORDER BY id LIMIT 1")->fetchColumn();
        self::assertSame('JSS 1 A', $old, 'History keeps the class the student was in that year.');

        self::assertFalse($this->promotion->apply($this->schoolA)['ok'], 'The same batch is not applied twice.');
    }

    public function testUndoPutsEveryoneBackAndMakesTheDecisionsDraftsAgain(): void
    {
        $this->draftAll();
        $this->promotion->apply($this->schoolA);
        $undo = $this->promotion->undo($this->schoolA);
        self::assertTrue($undo['ok']);
        self::assertSame($this->class['JSS 1 A'], (int) $this->profile($this->student['ada'])['class_id']);
        self::assertSame('active', $this->profile($this->student['chi'])['status']);
        foreach ($this->student as $id) {
            self::assertSame('in_progress', $this->outcome($id));
        }
        self::assertSame(3, $this->promotion->overview($this->schoolA)['totals']['pending']);
        self::assertTrue($this->promotion->apply($this->schoolA)['ok'], 'And it can be applied again.');
    }

    public function testRollingOverAfterPromotionIsNotBlocked(): void
    {
        $this->draftAll();
        $this->promotion->apply($this->schoolA);
        $plan = $this->c->get(SessionRolloverService::class)->preview($this->schoolA);
        self::assertFalse($plan['blocked'], 'Every student has an outcome, so the year can end.');
    }

    public function testOneSchoolCannotDecideOrApplyForAnother(): void
    {
        $this->draftAll();
        $bClass = (int) $this->c->get(SchoolClass::class)->all($this->schoolB)[0]['id'];
        $foreign = $this->promotion->save($this->schoolB, 1, $this->class['JSS 1 A'], [$this->student['ada'] => 'promote'], []);
        self::assertSame(0, $foreign['saved'], 'School B cannot save decisions for School A\'s class.');
        self::assertNull($this->promotion->roster($this->schoolB, $this->class['JSS 1 A'], 40));
        self::assertFalse($this->promotion->apply($this->schoolB)['ok'], 'School B has nothing to apply.');
        self::assertSame(3, $this->promotion->overview($this->schoolA)['totals']['pending'], 'School A\'s drafts are untouched.');
        self::assertSame(0, $this->promotion->overview($this->schoolB)['totals']['pending']);
        self::assertGreaterThan(0, $bClass);
    }
}
