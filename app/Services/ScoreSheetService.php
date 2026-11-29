<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use PDO;

/**
 * Score sheet (gradebook) for one class, subject and term: one row per student, one column per assessment.
 * A column with CBT / scanned-paper results is filled from them and locked; any other column is typed by the teacher
 * or imported from Excel. Typed scores are stored in score_entries and counted by ResultService::classSheet.
 */
final class ScoreSheetService
{
    public function __construct(private readonly Database $database, private readonly ResultService $results)
    {
    }

    private function t(string $table): string
    {
        return $this->database->tablePrefix() . $table;
    }

    /** True once the score sheet table exists (the database update has been applied). */
    public function available(): bool
    {
        try {
            $this->database->connection()->query('SELECT 1 FROM ' . $this->t('score_entries') . ' LIMIT 1');
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * @return array{columns: list<array{key:string, label:string, max:int, exam:bool}>, scheme: bool,
     *   students: list<array{id:int, name:string, admission_no:string, cells: array<string, array{value: ?float, locked: bool, tests: int}>, total: ?float}>}
     */
    public function grid(int $schoolId, int $classId, int $termId, string $subject, array $settings): array
    {
        $settings = $this->results->termSettings($termId, $settings);
        $columns = ResultService::entryColumns($settings);
        $components = ResultService::components($settings);
        $st = $this->database->connection()->prepare('SELECT u.id, u.name, sp.admission_no FROM ' . $this->t('student_profiles') . ' sp
            JOIN ' . $this->t('users') . ' u ON u.id = sp.user_id WHERE sp.school_id = ? AND sp.class_id = ? AND sp.status = \'active\' ORDER BY u.name');
        $st->execute([$schoolId, $classId]);
        $students = $st->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map('intval', array_column($students, 'id'));
        $cbt = $this->results->cbtMarks($schoolId, $termId, $ids, $components, false, $subject);
        $typed = $this->results->typedScores($schoolId, $termId, $ids, $subject);
        $rule = array_key_exists((string) ($settings['combine'] ?? ''), ResultService::COMBINE) ? (string) $settings['combine'] : 'average';
        $rows = [];
        foreach ($students as $s) {
            $id = (int) $s['id'];
            $cells = [];
            foreach ($columns as $c) {
                $list = $cbt[$id][$subject][$c['key']] ?? null;
                // On the simple split several tests are averaged (as on the report card); with a scheme the school's rule applies.
                $percent = $list === null ? null : ($components !== [] ? ResultService::combineScores($list, $rule) : ResultService::combineScores($list, 'average'));
                $cells[$c['key']] = $list !== null
                    ? ['value' => round($percent * $c['max'] / 100, 1), 'locked' => true, 'tests' => count($list)]
                    : ['value' => $typed[$id][$subject][$c['key']] ?? null, 'locked' => false, 'tests' => 0];
            }
            $rows[] = ['id' => $id, 'name' => (string) $s['name'], 'admission_no' => (string) $s['admission_no'], 'cells' => $cells, 'total' => self::total($columns, $cells, $components !== [])];
        }
        return ['columns' => $columns, 'scheme' => $components !== [], 'students' => $rows];
    }

    /**
     * Term score out of 100, as the report card computes it: with a scheme the columns add up; on the simple split
     * CA and Exam are weighted, and when only one exists it stands for the whole score.
     *
     * @param array<string, array{value: ?float}> $cells
     */
    public static function total(array $columns, array $cells, bool $scheme): ?float
    {
        $have = array_values(array_filter($columns, static fn (array $c): bool => ($cells[$c['key']]['value'] ?? null) !== null));
        if ($have === []) {
            return null;
        }
        if ($scheme || count($have) === count($columns)) {
            return round(array_sum(array_map(static fn (array $c): float => (float) $cells[$c['key']]['value'], $have)), 1);
        }
        $c = $have[0];
        return round((float) $cells[$c['key']]['value'] * 100 / $c['max'], 1);
    }

    /**
     * Check typed scores against the grid. Blank = clear the score (or, with $blankKeeps, leave it as it is).
     *
     * @param array<int|string, mixed> $input studentId => [column key => typed value]
     * @return array{changes: list<array{student:int, key:string, score:?float}>, errors: array<string, string>, skipped: int}
     */
    public static function check(array $grid, array $input, bool $blankKeeps = false): array
    {
        $byId = array_column($grid['students'], null, 'id');
        $columns = array_column($grid['columns'], null, 'key');
        $changes = [];
        $errors = [];
        $skipped = 0;
        foreach ($input as $sid => $cells) {
            $student = $byId[(int) $sid] ?? null;
            if ($student === null || !is_array($cells)) {
                continue; // not (or no longer) in this class
            }
            foreach ($cells as $key => $raw) {
                $key = (string) $key;
                if (!isset($columns[$key])) {
                    continue;
                }
                $cell = $student['cells'][$key];
                $text = str_replace(',', '.', trim((string) $raw));
                if ($cell['locked']) {
                    if ($text !== '') {
                        $skipped++;
                    }
                    continue; // filled from the CBT
                }
                if ($text === '') {
                    if (!$blankKeeps && $cell['value'] !== null) {
                        $changes[] = ['student' => (int) $sid, 'key' => $key, 'score' => null];
                    }
                    continue;
                }
                $field = 's' . (int) $sid . '_' . $key;
                $max = $columns[$key]['max'];
                if (!preg_match('/^\d{1,3}(\.\d+)?$/', $text)) {
                    $errors[$field] = $student['name'] . ' · ' . $columns[$key]['label'] . ': “' . mb_substr($text, 0, 12) . '” is not a number.';
                    continue;
                }
                $score = round((float) $text, 1);
                if ($score > $max) {
                    $errors[$field] = $student['name'] . ' · ' . $columns[$key]['label'] . ': ' . $text . ' is more than ' . $max . '.';
                    continue;
                }
                if ($cell['value'] === null || abs($cell['value'] - $score) > 0.001) {
                    $changes[] = ['student' => (int) $sid, 'key' => $key, 'score' => $score];
                }
            }
        }
        return ['changes' => $changes, 'errors' => $errors, 'skipped' => $skipped];
    }

    /**
     * Store checked changes in one transaction.
     *
     * @param list<array{student:int, key:string, score:?float}> $changes
     * @return array{saved:int, cleared:int}
     */
    public function apply(int $schoolId, int $termId, int $classId, string $subject, array $changes, int $userId): array
    {
        $saved = 0;
        $cleared = 0;
        $this->database->transaction(function () use ($schoolId, $termId, $classId, $subject, $changes, $userId, &$saved, &$cleared): void {
            $pdo = $this->database->connection();
            $upsert = $pdo->prepare('INSERT INTO ' . $this->t('score_entries') . ' (school_id, term_id, student_id, subject, component, class_id, score, entered_by, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE class_id = VALUES(class_id), score = VALUES(score), entered_by = VALUES(entered_by), updated_at = VALUES(updated_at)');
            $delete = $pdo->prepare('DELETE FROM ' . $this->t('score_entries') . ' WHERE school_id = ? AND term_id = ? AND student_id = ? AND subject = ? AND component = ?');
            $now = gmdate('Y-m-d H:i:s');
            foreach ($changes as $c) {
                if ($c['score'] === null) {
                    $delete->execute([$schoolId, $termId, $c['student'], $subject, $c['key']]);
                    $cleared += $delete->rowCount();
                    continue;
                }
                $upsert->execute([$schoolId, $termId, $c['student'], $subject, $c['key'], $classId, $c['score'], $userId, $now]);
                $saved++;
            }
        });
        return ['saved' => $saved, 'cleared' => $cleared];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} header and rows of the Excel template (current scores filled in) */
    public static function sheetRows(array $grid): array
    {
        $header = ['Admission No', 'Name'];
        foreach ($grid['columns'] as $c) {
            $header[] = $c['label'] . ' (' . $c['max'] . ')';
        }
        $rows = [];
        foreach ($grid['students'] as $s) {
            $row = [$s['admission_no'], $s['name']];
            foreach ($grid['columns'] as $c) {
                $v = $s['cells'][$c['key']]['value'];
                $row[] = $v === null ? '' : rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
            }
            $rows[] = $row;
        }
        return [$header, $rows];
    }

    /**
     * Read an uploaded sheet: students by admission number (or exact name when there is none), columns by their heading
     * ("1st CA", "1st CA (15)"). Returns typed values in the same shape as the form; blanks are left out (they keep the score).
     *
     * @param list<list<string>> $rows
     * @return array{input: array<int, array<string, string>>, problems: list<string>}
     */
    public static function readSheet(array $grid, array $rows): array
    {
        $norm = static fn (string $v): string => trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\(\s*\d+\s*\)\s*$/', '', mb_strtolower(trim($v)))));
        $problems = [];
        $headerAt = null;
        foreach (array_slice($rows, 0, 5, true) as $i => $row) {
            foreach ($row as $cell) {
                if (str_starts_with($norm((string) $cell), 'admission') || $norm((string) $cell) === 'name') {
                    $headerAt = $i;
                    break 2;
                }
            }
        }
        if ($headerAt === null) {
            return ['input' => [], 'problems' => ['The first row must be the headings: Admission No, Name, then one column per assessment. Download the template to see the layout.']];
        }
        $admCol = null;
        $nameCol = null;
        $cols = [];
        foreach ($rows[$headerAt] as $i => $cell) {
            $h = $norm((string) $cell);
            if ($admCol === null && str_starts_with($h, 'admission')) {
                $admCol = $i;
            } elseif ($nameCol === null && in_array($h, ['name', 'student', 'student name', 'full name'], true)) {
                $nameCol = $i;
            } else {
                foreach ($grid['columns'] as $c) {
                    if ($h !== '' && $h === $norm($c['label']) && !in_array($c['key'], $cols, true)) {
                        $cols[$i] = $c['key'];
                    }
                }
            }
        }
        if ($cols === []) {
            return ['input' => [], 'problems' => ['No assessment column was found. The headings must match: ' . implode(', ', array_column($grid['columns'], 'label')) . '.']];
        }
        $byAdm = [];
        $byName = [];
        foreach ($grid['students'] as $s) {
            if ($s['admission_no'] !== '') {
                $byAdm[mb_strtolower($s['admission_no'])] = $s['id'];
            }
            $byName[mb_strtolower($s['name'])][] = $s['id'];
        }
        $input = [];
        foreach (array_slice($rows, $headerAt + 1, null, true) as $i => $row) {
            $adm = $admCol !== null ? trim((string) ($row[$admCol] ?? '')) : '';
            $name = $nameCol !== null ? trim((string) ($row[$nameCol] ?? '')) : '';
            if ($adm === '' && $name === '') {
                continue;
            }
            $sid = $adm !== '' ? ($byAdm[mb_strtolower($adm)] ?? null) : (count($byName[mb_strtolower($name)] ?? []) === 1 ? $byName[mb_strtolower($name)][0] : null);
            if ($sid === null) {
                $problems[] = 'Row ' . ($i + 1) . ': ' . ($adm !== '' ? 'admission number ' . $adm : $name) . ' is not in this class.';
                continue;
            }
            foreach ($cols as $at => $key) {
                $v = trim((string) ($row[$at] ?? ''));
                if ($v !== '') {
                    $input[$sid][$key] = $v;
                }
            }
        }
        return ['input' => $input, 'problems' => array_slice($problems, 0, 20)];
    }
}
