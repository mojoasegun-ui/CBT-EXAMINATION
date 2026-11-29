<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Models\SchoolExam;
use PDO;

/**
 * Answer-key paper tests.
 *
 * The teacher prints their own question paper (e.g. past questions) and types only the correct letter for each number,
 * one key per paper version. Nothing else changes downstream: each number is a hidden placeholder question whose
 * correct option is always "A", and each version's key is stored as the printed option order of that number.
 *
 *   key letter "C" for number 7  ->  option order "BCAD" (printed C maps to the correct "A")
 *
 * So the phone scanner, PaperService::recordScan(), SittingService marking, results and report cards work unchanged.
 * Placeholders (bank_questions.key_only = 1) are shared per school and subject, archived, and never listed in the bank.
 */
final class AnswerKeyService
{
    public const MAX_QUESTIONS = 100; // one shading sheet holds 100 objective answers
    public const LETTERS = ['A', 'B', 'C', 'D'];

    public function __construct(
        private readonly Database $database,
        private readonly SchoolExam $exams,
        private readonly SittingService $sittingService,
        private readonly AuditService $audit,
    ) {
    }

    public static function isKeyOnly(array $exam): bool
    {
        return !empty($exam['settings']['key_only']);
    }

    /**
     * Clean a typed key: keeps the letters A–D in order and ignores numbers, spaces and punctuation,
     * so "BDAC", "b d a c", "1.B 2.D 3.A 4.C" and "1B,2D,3A,4C" all become "BDAC".
     */
    public static function cleanKey(string $raw): string
    {
        $raw = strtoupper($raw);
        // "1.B 2.D": drop the numbers first so they never merge with letters.
        $raw = preg_replace('/\d+/', ' ', $raw) ?? '';
        return implode('', array_filter(str_split($raw), static fn (string $c): bool => in_array($c, self::LETTERS, true)));
    }

    /** Printed option order that makes $letter the right answer (correct option is always "A"). */
    public static function orderFor(string $letter): string
    {
        $index = array_search($letter, self::LETTERS, true);
        if ($index === false) {
            throw new HttpException(422, 'Answers must be A, B, C or D.');
        }
        $others = ['B', 'C', 'D'];
        $order = [];
        for ($i = 0; $i < 4; $i++) {
            $order[] = $i === $index ? 'A' : array_shift($others);
        }
        return implode('', $order);
    }

    /** The key letter stored in an option order. */
    public static function letterOf(string $order): string
    {
        $pos = strpos($order, 'A');
        return $pos === false ? '?' : self::LETTERS[$pos];
    }

    /** @return array<string, string> version => "BDAC…" read back from the frozen versions */
    public function keys(int $examId): array
    {
        $out = [];
        foreach ($this->versionRows($examId) as $version => $items) {
            $out[$version] = implode('', array_map(static fn (array $item): string => self::letterOf((string) $item['option_order']), $items));
        }
        return $out;
    }

    public function scannedCount(int $examId): int
    {
        $st = $this->pdo()->prepare('SELECT COUNT(*) FROM ' . $this->t('exam_sittings') . ' WHERE exam_id = ? AND mode = \'paper\'');
        $st->execute([$examId]);
        return (int) $st->fetchColumn();
    }

    /**
     * Validate the form. $keys: version => typed key.
     *
     * @param array<string, mixed> $in
     * @return array{errors: array<string, string>, count: int, keys: array<string, string>}
     */
    public static function validateKeys(array $in, array $keys): array
    {
        $errors = [];
        $count = (int) ($in['question_count'] ?? 0);
        if ($count < 1 || $count > self::MAX_QUESTIONS) {
            $errors['question_count'] = 'Choose between 1 and ' . self::MAX_QUESTIONS . ' questions (one answer sheet holds ' . self::MAX_QUESTIONS . ').';
        }
        $versions = max(1, min(4, (int) ($in['versions'] ?? 1)));
        $clean = [];
        foreach (array_slice(self::LETTERS, 0, $versions) as $v) {
            $key = self::cleanKey((string) ($keys[$v] ?? ''));
            $clean[$v] = $key;
            if ($count >= 1 && strlen($key) !== $count) {
                $errors['key_' . $v] = sprintf('Paper %s has %d answer%s; it needs %d.', $v, strlen($key), strlen($key) === 1 ? '' : 's', $count);
            }
        }
        return ['errors' => $errors, 'count' => $count, 'keys' => $clean];
    }

    /**
     * Create or update an answer-key test.
     *
     * @param array{title:string, type:string, term_id:?int, starts_at:string, ends_at:string, duration_minutes:int, instructions:?string, settings:array} $exam
     * @param list<int> $classIds
     * @param array<string, string> $keys version => cleaned key (all the same length)
     * @return array{id:int, regraded:int}
     */
    public function save(int $schoolId, ?int $examId, int $userId, array $exam, string $subject, int $count, array $keys, array $classIds): array
    {
        if ($count < 1 || $count > self::MAX_QUESTIONS) {
            throw new HttpException(422, 'Choose between 1 and ' . self::MAX_QUESTIONS . ' questions.');
        }
        foreach ($keys as $v => $key) {
            if (!in_array($v, self::LETTERS, true) || strlen($key) !== $count || self::cleanKey($key) !== $key) {
                throw new HttpException(422, 'Every paper version needs exactly ' . $count . ' answers (A–D).');
            }
        }
        $existing = $examId !== null ? $this->exams->find($schoolId, $examId) : null;
        if ($examId !== null && ($existing === null || !self::isKeyOnly($existing))) {
            throw new HttpException(404, 'That answer-key test could not be found.');
        }
        return $this->database->transaction(function () use ($schoolId, $examId, $userId, $exam, $subject, $count, $keys, $classIds, $existing): array {
            $scanned = $examId !== null ? $this->scannedCount($examId) : 0;
            $oldKeys = $examId !== null ? $this->keys($examId) : [];
            if ($scanned > 0) {
                // Once sheets are marked, only the answers may change (they are re-marked); the shape is fixed.
                if ($existing['papers'][0]['subject'] !== $subject || strlen((string) reset($oldKeys)) !== $count) {
                    throw new HttpException(422, 'Sheets have already been scanned, so the subject and the number of questions can no longer change. You can still correct answers.');
                }
                foreach ($this->scannedVersions($examId) as $v) {
                    if (!isset($keys[$v])) {
                        throw new HttpException(422, 'Paper ' . $v . ' already has scanned sheets, so it must keep its answer key.');
                    }
                }
            }
            $exam['settings'] = array_replace(SchoolExam::DEFAULT_SETTINGS, $exam['settings'], [
                'key_only' => true, 'delivery' => 'paper', 'versions' => count($keys),
                'shuffle_questions' => false, 'shuffle_options' => false, 'show_review' => false, 'proctoring' => 'off',
            ]);
            $id = $this->exams->save($schoolId, $examId, $userId, $exam, [
                ['subject' => $subject, 'mode' => 'fixed', 'question_count' => $count, 'topics' => [], 'difficulty' => ''],
            ], $classIds);
            $saved = $this->exams->find($schoolId, $id) ?? throw new HttpException(500, 'The test could not be saved.');
            $paperId = (int) $saved['papers'][0]['id'];
            $placeholders = $this->placeholders($schoolId, $subject, $count, $userId);
            $this->exams->setFixedQuestions($paperId, $placeholders);
            $this->writeVersions($id, $paperId, $placeholders, $keys);
            if ($existing === null || $existing['status'] === 'draft') {
                // Written in class on paper: nothing for students to open, so it is ready as soon as it is saved.
                $this->exams->setStatus($schoolId, $id, 'published');
            }
            $regraded = 0;
            if ($scanned > 0) {
                $regraded = $this->remark($id, $keys);
            }
            $changed = $oldKeys !== [] && $oldKeys !== $keys;
            $this->audit->record($examId === null ? 'exam.key_created' : ($changed ? 'exam.key_changed' : 'exam.saved'),
                ($examId === null ? 'Created' : 'Saved') . ' answer-key test “' . $exam['title'] . '”' . ($regraded > 0 ? ' and re-marked ' . $regraded . ' sheet(s)' : ''),
                'exam', $id, schoolId: $schoolId);
            return ['id' => $id, 'regraded' => $regraded];
        });
    }

    /**
     * Hidden numbered questions 1..$count for a school and subject, created on first use. Shared by every answer-key
     * test of that subject: the key lives in each test's versions, never in these rows.
     *
     * @return list<int> ids in number order
     */
    public function placeholders(int $schoolId, string $subject, int $count, int $userId): array
    {
        $prints = [];
        for ($n = 1; $n <= $count; $n++) {
            $prints[$n] = sha1('examcore-answer-key|' . $subject . '|' . $n);
        }
        $st = $this->pdo()->prepare('SELECT id, fingerprint FROM ' . $this->t('bank_questions') . ' WHERE school_id = ? AND key_only = 1 AND subject = ? AND fingerprint IN ('
            . implode(',', array_fill(0, $count, '?')) . ')');
        $st->execute([$schoolId, $subject, ...array_values($prints)]);
        $found = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id', 'fingerprint');
        $ins = $this->pdo()->prepare('INSERT INTO ' . $this->t('bank_questions') . ' (school_id, subject, topic, level, difficulty, source, body, option_a, option_b, option_c, option_d,
            correct_option, marks, status, fingerprint, key_only, created_by, created_at, updated_at)
            VALUES (?, ?, NULL, \'any\', \'medium\', \'teacher\', ?, \'A\', \'B\', \'C\', \'D\', \'A\', 1.00, \'archived\', ?, 1, ?, ?, ?)');
        $now = gmdate('Y-m-d H:i:s');
        $ids = [];
        foreach ($prints as $n => $print) {
            if (!isset($found[$print])) {
                $ins->execute([$schoolId, $subject, 'Question ' . $n . ' (on the printed paper)', $print, $userId, $now, $now]);
                $found[$print] = (int) $this->pdo()->lastInsertId();
            }
            $ids[] = (int) $found[$print];
        }
        return $ids;
    }

    /**
     * "Duplicate" support: give a freshly copied test the same answer keys (its paper row has a new id).
     *
     * @return array<string, string> the copied keys
     */
    public function copyKey(int $fromExamId, int $toExamId): array
    {
        $keys = $this->keys($fromExamId);
        $st = $this->pdo()->prepare('SELECT id FROM ' . $this->t('school_exam_papers') . ' WHERE exam_id = ? ORDER BY position LIMIT 1');
        $st->execute([$toExamId]);
        $paperId = (int) $st->fetchColumn();
        $q = $this->pdo()->prepare('SELECT question_id FROM ' . $this->t('school_exam_questions') . ' WHERE paper_id = ? ORDER BY position');
        $q->execute([$paperId]);
        $placeholders = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        if ($keys === [] || $paperId === 0 || count($placeholders) !== strlen((string) reset($keys))) {
            return [];
        }
        $this->database->transaction(fn () => $this->writeVersions($toExamId, $paperId, $placeholders, $keys));
        return $keys;
    }

    // ---- Internals -----------------------------------------------------------------------------

    /** @param list<int> $placeholders @param array<string, string> $keys */
    private function writeVersions(int $examId, int $paperId, array $placeholders, array $keys): void
    {
        $this->pdo()->prepare('DELETE FROM ' . $this->t('school_exam_versions') . ' WHERE exam_id = ?')->execute([$examId]);
        $ins = $this->pdo()->prepare('INSERT INTO ' . $this->t('school_exam_versions') . ' (exam_id, version, items, created_at) VALUES (?, ?, ?, ?)');
        foreach ($keys as $v => $key) {
            $items = [];
            foreach ($placeholders as $i => $qid) {
                $items[] = ['paper_id' => $paperId, 'question_id' => $qid, 'option_order' => self::orderFor($key[$i])];
            }
            $ins->execute([$examId, $v, json_encode($items), gmdate('Y-m-d H:i:s')]);
        }
    }

    /**
     * After a key correction: each scanned sheet keeps the bubble the student shaded, read against the new key, then is re-marked.
     *
     * @param array<string, string> $keys
     */
    private function remark(int $examId, array $keys): int
    {
        $sittings = $this->pdo()->prepare('SELECT id, version FROM ' . $this->t('exam_sittings') . ' WHERE exam_id = ? AND mode = \'paper\'');
        $sittings->execute([$examId]);
        $items = $this->pdo()->prepare('SELECT position, option_order, answer FROM ' . $this->t('exam_sitting_items') . ' WHERE sitting_id = ? ORDER BY position');
        $update = $this->pdo()->prepare('UPDATE ' . $this->t('exam_sitting_items') . ' SET option_order = ?, answer = ? WHERE sitting_id = ? AND position = ?');
        $done = 0;
        foreach ($sittings->fetchAll(PDO::FETCH_ASSOC) as $sitting) {
            $key = $keys[(string) $sitting['version']] ?? null;
            if ($key === null) {
                continue;
            }
            $items->execute([(int) $sitting['id']]);
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $n = (int) $item['position'];
                $newOrder = self::orderFor($key[$n - 1]);
                $answer = null;
                if ($item['answer'] !== null) {
                    $shaded = strpos((string) $item['option_order'], (string) $item['answer']); // which printed bubble was shaded
                    $answer = $shaded === false ? null : $newOrder[$shaded];
                }
                $update->execute([$newOrder, $answer, (int) $sitting['id'], $n]);
            }
            $this->sittingService->regrade((int) $sitting['id']);
            $done++;
        }
        return $done;
    }

    /** @return list<string> versions that already have scanned sheets */
    private function scannedVersions(int $examId): array
    {
        $st = $this->pdo()->prepare('SELECT DISTINCT version FROM ' . $this->t('exam_sittings') . ' WHERE exam_id = ? AND mode = \'paper\' AND version IS NOT NULL');
        $st->execute([$examId]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array<string, list<array{paper_id:int, question_id:int, option_order:string}>> */
    private function versionRows(int $examId): array
    {
        $st = $this->pdo()->prepare('SELECT version, items FROM ' . $this->t('school_exam_versions') . ' WHERE exam_id = ? ORDER BY version');
        $st->execute([$examId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['version']] = json_decode((string) $row['items'], true) ?: [];
        }
        return $out;
    }

    private function pdo(): PDO
    {
        return $this->database->connection();
    }

    private function t(string $table): string
    {
        return $this->database->tablePrefix() . $table;
    }
}
