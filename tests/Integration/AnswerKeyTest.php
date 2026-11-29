<?php
declare(strict_types=1);

namespace ExamCore\Tests\Integration;

use ExamCore\Core\Database;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Models\BankQuestion;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolExam;
use ExamCore\Services\AnswerKeyService;
use ExamCore\Services\PaperService;
use ExamCore\Services\SittingService;
use ExamCore\Services\StudentService;

/** Answer-key paper tests: the teacher's own printed paper, only the letters typed; scanning and marking unchanged. */
final class AnswerKeyTest extends TenantTestCase
{
    private const EXAM_TABLES = ['exam_snapshots', 'exam_sitting_events', 'exam_sitting_items', 'exam_sittings', 'school_exam_versions', 'school_exam_questions', 'school_exam_classes', 'school_exam_papers', 'school_exams'];

    private AnswerKeyService $keys;
    private int $admin;
    private int $classId;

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
        $this->keys = $this->c->get(AnswerKeyService::class);
        $this->admin = (int) $pdo->query("SELECT id FROM cbt_users WHERE school_id = {$this->schoolA} AND role = 'school_admin' LIMIT 1")->fetchColumn();
        $this->classId = (int) $this->c->get(SchoolClass::class)->all($this->schoolA)[0]['id'];
    }

    private function student(string $name): int
    {
        $service = $this->c->get(StudentService::class);
        return (int) $service->create($this->schoolA, $service->validate($this->schoolA, ['name' => $name, 'class_id' => $this->classId])['data'])['user_id'];
    }

    /** @param array<string, string> $keys */
    private function makeTest(array $keys, int $count, ?int $id = null, string $subject = 'Mathematics'): int
    {
        return $this->keys->save($this->schoolA, $id, $this->admin, [
            'term_id' => null, 'title' => 'JSS 2 Maths past questions', 'type' => 'test', 'starts_at' => gmdate('Y-m-d 00:00:00'), 'ends_at' => gmdate('Y-m-d 23:59:00'),
            'duration_minutes' => 60, 'instructions' => null, 'settings' => ['result_release' => 'manual', 'pass_mark' => 50, 'theory_max' => 0, 'theory' => ''],
        ], $subject, $count, $keys, [$this->classId])['id'];
    }

    private function exam(int $id): array
    {
        return $this->c->get(SchoolExam::class)->find($this->schoolA, $id);
    }

    public function testTypingStylesAllBecomeTheSameKey(): void
    {
        foreach (['BDAC', 'b d a c', '1.B 2.D 3.A 4.C', '1B,2D,3A,4C', "1) b\n2) d\n3) a\n4) c", '1-B 2-D 3-A 4-C'] as $typed) {
            self::assertSame('BDAC', AnswerKeyService::cleanKey($typed), $typed);
        }
        foreach (['A', 'B', 'C', 'D'] as $l) {
            self::assertSame($l, AnswerKeyService::letterOf(AnswerKeyService::orderFor($l)), 'Order round-trips for ' . $l);
        }
    }

    public function testCreatingStoresTheKeysAndKeepsPlaceholdersOutOfTheBank(): void
    {
        $id = $this->makeTest(['A' => 'BDAC', 'B' => 'CABD'], 4);
        $exam = $this->exam($id);
        self::assertTrue(AnswerKeyService::isKeyOnly($exam));
        self::assertSame('paper', $exam['settings']['delivery']);
        self::assertSame('published', $exam['status'], 'Ready to print and scan as soon as it is saved.');
        self::assertSame(['A' => 'BDAC', 'B' => 'CABD'], $this->keys->keys($id));

        $bank = $this->c->get(BankQuestion::class);
        self::assertSame(0, $bank->search($this->schoolA, [], 1, 50)['total'], 'Placeholders never show in the bank list.');
        self::assertSame(0, $bank->search($this->schoolA, ['status' => 'archived'], 1, 50)['total']);
        self::assertSame(0, $bank->countByStatus($this->schoolA, 'archived'));
        self::assertSame([], $bank->health($this->schoolA));
        self::assertSame([], $this->c->get(SchoolExam::class)->questionPool($this->schoolA, 'Mathematics', [], null), 'Never drawn into a random paper.');
        $placeholder = (int) $this->pdo()->query("SELECT id FROM cbt_bank_questions WHERE school_id = {$this->schoolA} AND key_only = 1 LIMIT 1")->fetchColumn();
        self::assertNull($bank->find($this->schoolA, $placeholder), 'Cannot be opened or edited from the bank.');
        self::assertSame(0, $bank->update($this->schoolA, $placeholder, ['body' => 'Hacked']));

        $this->expectException(HttpException::class);
        $this->c->get(PaperService::class)->versions($this->schoolA, $exam, true); // "Recreate papers" must never overwrite a typed key
    }

    public function testPlaceholdersAreSharedNotMultiplied(): void
    {
        $this->makeTest(['A' => 'ABCD'], 4);
        $this->makeTest(['A' => 'DCBAABCD'], 8);
        self::assertSame(8, (int) $this->pdo()->query("SELECT COUNT(*) FROM cbt_bank_questions WHERE school_id = {$this->schoolA} AND key_only = 1")->fetchColumn());
    }

    public function testScannedSheetsAreMarkedAgainstTheTypedKey(): void
    {
        $id = $this->makeTest(['A' => 'BDAC', 'B' => 'CABD'], 4);
        $paper = $this->c->get(PaperService::class);
        $ada = $this->student('Ada Paper');
        $bayo = $this->student('Bayo Paper');
        $a = $paper->recordScan($this->schoolA, $this->exam($id), $ada, 'A', [1 => 'B', 2 => 'D', 3 => 'A', 4 => 'A'], null, null, $this->admin, false);
        $b = $paper->recordScan($this->schoolA, $this->exam($id), $bayo, 'B', [1 => 'C', 2 => 'A', 3 => 'B', 4 => 'D'], null, null, $this->admin, false);
        self::assertSame(3, (int) $a['score'], 'Paper A: three right, number 4 wrong.');
        self::assertSame(75.0, (float) $a['percent']);
        self::assertSame(4, (int) $b['score'], 'Paper B is marked with its own key.');
    }

    public function testCorrectingTheKeyAfterScanningReMarksEverySheet(): void
    {
        $id = $this->makeTest(['A' => 'BDAC'], 4);
        $ada = $this->student('Ada Paper');
        $sitting = $this->c->get(PaperService::class)->recordScan($this->schoolA, $this->exam($id), $ada, 'A', [1 => 'B', 2 => 'D', 3 => 'A', 4 => 'A', ], null, null, $this->admin, false);
        self::assertSame(3, (int) $sitting['score']);

        $result = $this->keys->save($this->schoolA, $id, $this->admin, $this->exam($id), 'Mathematics', 4, ['A' => 'BDAA'], [$this->classId]);
        self::assertSame(1, $result['regraded']);
        $row = $this->pdo()->query('SELECT score, percent FROM cbt_exam_sittings WHERE id = ' . (int) $sitting['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(4, (int) $row['score'], 'Number 4 was shaded A, which is now the right answer.');
        self::assertSame('BDAA', $this->keys->keys($id)['A']);

        // What she shaded is kept: put the key back and she is back to 3.
        $this->keys->save($this->schoolA, $id, $this->admin, $this->exam($id), 'Mathematics', 4, ['A' => 'BDAC'], [$this->classId]);
        self::assertSame(3, (int) $this->pdo()->query('SELECT score FROM cbt_exam_sittings WHERE id = ' . (int) $sitting['id'])->fetchColumn());

        $this->expectException(HttpException::class);
        $this->keys->save($this->schoolA, $id, $this->admin, $this->exam($id), 'Mathematics', 5, ['A' => 'BDACA'], [$this->classId]); // shape is fixed once scanned
    }

    public function testDuplicateCopiesTheKey(): void
    {
        $id = $this->makeTest(['A' => 'BDAC', 'B' => 'CABD'], 4);
        $exams = $this->c->get(SchoolExam::class);
        $source = $this->exam($id);
        $copyId = $exams->save($this->schoolA, null, $this->admin, ['title' => 'Copy'] + $source, $source['papers'], $source['class_ids']);
        foreach ($exams->find($this->schoolA, $copyId)['papers'] as $i => $p) {
            $exams->setFixedQuestions((int) $p['id'], $exams->fixedQuestionIds((int) $source['papers'][$i]['id']));
        }
        self::assertSame(['A' => 'BDAC', 'B' => 'CABD'], $this->keys->copyKey($id, $copyId));
        self::assertSame(['A' => 'BDAC', 'B' => 'CABD'], $this->keys->keys($copyId));
    }

    public function testPastedQuestionsGoIntoTheBankWithTheNormalChecks(): void
    {
        $service = $this->c->get(\ExamCore\Services\QuestionBankService::class);
        $text = "| Question | Option A | Option B | Option C | Option D | Answer |\n|---|---|---|---|---|---|\n"
            . "| 1. What is 2 + 2? | 3 | 4 | 5 | 6 | B |\n| Capital of Nigeria? | Lagos | Abuja | Kano | Ibadan | ? |\n| What is 2 + 2? | 3 | 4 | 5 | 6 | B |";
        $result = $service->importPaste($this->schoolA, $this->admin, $text, ['Mathematics'], 'Mathematics', 'published', 'teacher');
        self::assertSame(1, $result['created']);
        self::assertSame(1, $result['duplicates'], 'The same question twice is imported once.');
        self::assertSame(2, $result['errors'][0]['row'], 'Rows are counted like questions: the second one needs fixing.');
        $bank = $this->c->get(BankQuestion::class)->search($this->schoolA, [], 1, 10);
        self::assertSame(1, $bank['total']);
        self::assertSame('What is 2 + 2?', $bank['rows'][0]['body'], 'The leading "1." is removed.');
        self::assertSame('B', $bank['rows'][0]['correct_option']);
        self::assertSame(0, $this->c->get(BankQuestion::class)->search($this->schoolB, [], 1, 10)['total'], 'Only the importing school gets them.');
    }

    public function testKeysMustMatchTheNumberOfQuestions(): void
    {
        $check = AnswerKeyService::validateKeys(['question_count' => 5, 'versions' => 2], ['A' => 'ABCDA', 'B' => 'ABC']);
        self::assertArrayNotHasKey('key_A', $check['errors']);
        self::assertSame('Paper B has 3 answers; it needs 5.', $check['errors']['key_B']);
        self::assertSame(['A' => 'ABCDA', 'B' => 'ABC'], $check['keys']);
    }
}
