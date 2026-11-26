<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Core\FileCache;
use PDO;

/**
 * Public practice (the WAEC / NECO / JAMB home page) reads practice sets, not the bank.
 * This service is the bridge from the platform bank (school_id IS NULL) to those sets:
 *  - place(): a published platform question tagged with a board and year goes straight into that year's set;
 *  - build(): makes the missing year sets from the whole published pool (what `php cbt bank:build-sets` runs).
 * Only plain A–D questions can go public: the practice player has no option E, images or passages.
 */
final class PracticeSetService
{
    /** board key => [label, questions per set, minutes per question] */
    public const BOARDS = ['jamb' => ['JAMB', 40, 0.75], 'waec' => ['WAEC', 50, 1.2], 'neco' => ['NECO', 50, 1.2]];
    public const FIRST_YEAR = 2005;
    public const LAST_YEAR = 2026;

    public function __construct(private readonly Database $database)
    {
    }

    private function pdo(): PDO
    {
        return $this->database->connection();
    }

    /** Why a platform question cannot appear in public practice, or null when it can. @param array<string, mixed> $q */
    public static function blocker(array $q): ?string
    {
        if (!empty($q['image_path'])) {
            return 'it has an image (public practice shows text only)';
        }
        if (!empty($q['passage_id'])) {
            return 'it is linked to a passage';
        }
        if (trim((string) ($q['option_e'] ?? '')) !== '') {
            return 'it has an option E (public practice uses A–D)';
        }
        foreach (['a', 'b', 'c', 'd'] as $l) {
            if (trim((string) ($q['option_' . $l] ?? '')) === '') {
                return 'option ' . strtoupper($l) . ' is empty (public practice needs A–D)';
            }
        }
        return null;
    }

    /**
     * Put one published platform question into its board/subject/year set (made if missing). Safe to repeat.
     *
     * @param array<string, mixed> $q a cbt_bank_questions row
     * @return array{placed: bool, message: string}
     */
    public function place(array $q): array
    {
        if (($q['school_id'] ?? null) !== null || ($q['status'] ?? '') !== 'published') {
            return ['placed' => false, 'message' => ''];
        }
        $board = strtolower((string) ($q['exam_body'] ?? ''));
        $year = (int) ($q['year'] ?? 0);
        if (!isset(self::BOARDS[$board]) || $year < 1990 || $year > 2100) {
            return ['placed' => false, 'message' => 'Not on public practice yet: choose WAEC, NECO or JAMB and a year to place it in a practice set, or press “Update public practice”.'];
        }
        if (($why = self::blocker($q)) !== null) {
            return ['placed' => false, 'message' => 'Kept out of public practice because ' . $why . '.'];
        }
        [$label, , $perQuestion] = self::BOARDS[$board];
        $pdo = $this->pdo();
        $typeId = (int) $pdo->query('SELECT id FROM cbt_exam_types WHERE slug = ' . $pdo->quote($board))->fetchColumn();
        if ($typeId === 0) {
            return ['placed' => false, 'message' => 'The ' . $label . ' exam type is missing.'];
        }
        $subject = trim((string) $q['subject']);
        $pdo->beginTransaction();
        try {
            $subjectId = $this->subjectId($subject);
            $find = $pdo->prepare('SELECT id FROM cbt_exams WHERE exam_type_id = ? AND subject_id = ? AND year = ? ORDER BY id LIMIT 1 FOR UPDATE');
            $find->execute([$typeId, $subjectId, $year]);
            $examId = (int) $find->fetchColumn();
            if ($examId === 0) {
                $pdo->prepare('INSERT INTO cbt_exams (exam_type_id, subject_id, year, title, duration_minutes, total_questions, is_active) VALUES (?, ?, ?, ?, 10, 0, 1)')
                    ->execute([$typeId, $subjectId, $year, "{$label}-style {$subject} Practice Series {$year}"]);
                $examId = (int) $pdo->lastInsertId();
            }
            $dupe = $pdo->prepare('SELECT 1 FROM cbt_questions WHERE exam_id = ? AND question_text = ? LIMIT 1');
            $dupe->execute([$examId, $q['body']]);
            if ($dupe->fetchColumn()) {
                $pdo->commit();
                return ['placed' => true, 'message' => "Already in public practice: {$label} {$subject} {$year}."];
            }
            $next = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM cbt_questions WHERE exam_id = ' . $examId)->fetchColumn();
            $pdo->prepare('INSERT INTO cbt_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, marks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)')
                ->execute([$examId, $q['body'], $q['option_a'], $q['option_b'], $q['option_c'], $q['option_d'], strtoupper((string) $q['correct_option']), (string) ($q['explanation'] ?? ''), $next]);
            $count = (int) $pdo->query('SELECT COUNT(*) FROM cbt_questions WHERE exam_id = ' . $examId)->fetchColumn();
            $pdo->prepare('UPDATE cbt_exams SET total_questions = ?, duration_minutes = ?, is_active = 1 WHERE id = ?')
                ->execute([$count, max(10, (int) ceil($count * $perQuestion)), $examId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->flushCache();
        return ['placed' => true, 'message' => "Live on public practice: {$label} {$subject} {$year} (now {$count} questions)."];
    }

    /**
     * Make every missing year set from the published platform pool.
     *
     * @param callable(string): void|null $log
     * @return int sets made
     */
    public function build(string $only = '', int $from = self::FIRST_YEAR, int $to = self::LAST_YEAR, ?callable $log = null): int
    {
        $pdo = $this->pdo();
        $from = max(self::FIRST_YEAR, $from);
        $to = min(self::LAST_YEAR, $to);
        $typeIds = $pdo->query('SELECT slug, id FROM cbt_exam_types')->fetchAll(PDO::FETCH_KEY_PAIR);

        // Retire the first-generation starter sets (their year was just the creation year); delete when nobody has attempted them.
        $pdo->exec("UPDATE cbt_exams SET is_active = 0 WHERE title LIKE 'WAEC-style % Practice Set 1'");
        $pdo->exec("DELETE q FROM cbt_questions q JOIN cbt_exams e ON e.id = q.exam_id WHERE e.title LIKE 'WAEC-style % Practice Set 1' AND NOT EXISTS (SELECT 1 FROM cbt_attempts a WHERE a.exam_id = e.id)");
        $pdo->exec("DELETE e FROM cbt_exams e WHERE e.title LIKE 'WAEC-style % Practice Set 1' AND NOT EXISTS (SELECT 1 FROM cbt_attempts a WHERE a.exam_id = e.id)");

        $plain = "school_id IS NULL AND status = 'published' AND passage_id IS NULL AND image_path IS NULL AND (option_e IS NULL OR option_e = '')";
        $subjects = $pdo->query("SELECT DISTINCT subject FROM cbt_bank_questions WHERE {$plain}")->fetchAll(PDO::FETCH_COLUMN);
        $exists = $pdo->prepare('SELECT 1 FROM cbt_exams WHERE exam_type_id = ? AND subject_id = ? AND year = ? LIMIT 1');
        $addExam = $pdo->prepare('INSERT INTO cbt_exams (exam_type_id, subject_id, year, title, duration_minutes, total_questions, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $addQuestion = $pdo->prepare('INSERT INTO cbt_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, marks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)');
        $made = 0;

        foreach ($subjects as $subject) {
            $pool = $pdo->prepare("SELECT id, topic, body, option_a, option_b, option_c, option_d, correct_option, explanation FROM cbt_bank_questions WHERE {$plain} AND subject = ? ORDER BY id");
            $pool->execute([$subject]);
            $rows = $pool->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) < 15) {
                continue;
            }
            $subjectId = $this->subjectId((string) $subject);
            foreach (self::BOARDS as $key => [$label, $base, $perQuestion]) {
                if (($only !== '' && $only !== $key) || !isset($typeIds[$key])) {
                    continue;
                }
                $size = (int) min($base, max(15, floor(count($rows) * 0.6)));
                $minutes = max(10, (int) ceil($size * $perQuestion));
                for ($year = $from; $year <= $to; $year++) {
                    $exists->execute([$typeIds[$key], $subjectId, $year]);
                    if ($exists->fetchColumn()) {
                        continue;
                    }
                    $picked = self::pickSet($rows, $size, crc32("{$key}|{$subject}|{$year}"));
                    $pdo->beginTransaction();
                    $addExam->execute([$typeIds[$key], $subjectId, $year, "{$label}-style {$subject} Practice Series {$year}", $minutes, count($picked)]);
                    $examId = (int) $pdo->lastInsertId();
                    foreach ($picked as $n => $q) {
                        $addQuestion->execute([$examId, $q['body'], $q['option_a'], $q['option_b'], $q['option_c'], $q['option_d'], $q['correct_option'], (string) ($q['explanation'] ?? ''), $n + 1]);
                    }
                    $pdo->commit();
                    $made++;
                }
                if ($log !== null) {
                    $log(sprintf('  %-5s %-26s %d questions per set', $label, $subject, $size));
                }
            }
        }
        $this->flushCache();
        return $made;
    }

    /** @return array{sets: int, questions: int, subjects: int, ready: int, waiting: list<array{subject: string, count: int}>} */
    public function stats(): array
    {
        $pdo = $this->pdo();
        $plain = "school_id IS NULL AND status = 'published' AND passage_id IS NULL AND image_path IS NULL AND (option_e IS NULL OR option_e = '')";
        $bySubject = $pdo->query("SELECT subject, COUNT(*) FROM cbt_bank_questions WHERE {$plain} GROUP BY subject ORDER BY subject")->fetchAll(PDO::FETCH_KEY_PAIR);
        $live = array_map('strtolower', $pdo->query('SELECT DISTINCT s.name FROM cbt_exams e JOIN cbt_subjects s ON s.id = e.subject_id WHERE e.is_active = 1')->fetchAll(PDO::FETCH_COLUMN));
        $waiting = [];
        foreach ($bySubject as $subject => $count) {
            if (!in_array(strtolower((string) $subject), $live, true)) {
                $waiting[] = ['subject' => (string) $subject, 'count' => (int) $count];
            }
        }
        return [
            'sets' => (int) $pdo->query('SELECT COUNT(*) FROM cbt_exams WHERE is_active = 1')->fetchColumn(),
            'questions' => (int) $pdo->query('SELECT COUNT(*) FROM cbt_questions q JOIN cbt_exams e ON e.id = q.exam_id WHERE e.is_active = 1')->fetchColumn(),
            'subjects' => count($live),
            'ready' => array_sum(array_map('intval', $bySubject)),
            'waiting' => $waiting,
        ];
    }

    private function subjectId(string $subject): int
    {
        $pdo = $this->pdo();
        $find = $pdo->prepare('SELECT id FROM cbt_subjects WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $find->execute([$subject]);
        $id = (int) $find->fetchColumn();
        if ($id === 0) {
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($subject)), '-');
            $pdo->prepare('INSERT INTO cbt_subjects (slug, name, icon, is_active) VALUES (?, ?, ?, 1)')->execute([$slug, $subject, 'chart']);
            $id = (int) $pdo->lastInsertId();
        }
        return $id;
    }

    private function flushCache(): void
    {
        try {
            (new FileCache(dirname(__DIR__, 2) . '/storage/cache'))->flush();
        } catch (\Throwable) {
            // A stale list for ten minutes is acceptable; never fail the save over the cache.
        }
    }

    /**
     * Topic-balanced, seeded pick: shuffle each topic and the topic order, then deal round-robin.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private static function pickSet(array $rows, int $size, int $seed): array
    {
        mt_srand($seed);
        $byTopic = [];
        foreach ($rows as $r) {
            $byTopic[(string) $r['topic']][] = $r;
        }
        ksort($byTopic);
        foreach ($byTopic as &$list) {
            for ($i = count($list) - 1; $i > 0; $i--) {
                $j = mt_rand(0, $i);
                [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
            }
        }
        unset($list);
        $topics = array_keys($byTopic);
        for ($i = count($topics) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$topics[$i], $topics[$j]] = [$topics[$j], $topics[$i]];
        }
        $out = [];
        while (count($out) < $size) {
            $progress = false;
            foreach ($topics as $t) {
                if ($byTopic[$t] !== [] && count($out) < $size) {
                    $out[] = array_pop($byTopic[$t]);
                    $progress = true;
                }
            }
            if (!$progress) {
                break;
            }
        }
        for ($i = count($out) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$out[$i], $out[$j]] = [$out[$j], $out[$i]];
        }
        mt_srand();
        return $out;
    }
}
