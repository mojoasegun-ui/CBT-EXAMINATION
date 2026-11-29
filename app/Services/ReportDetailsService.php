<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use PDO;

/**
 * What the form teacher adds to a report card besides the scores: attendance, behaviour (affective) and skills
 * (psychomotor) ratings on a 1-5 scale, and the class teacher's comment. Stored per student and term in report_remarks.
 * The trait lists, the report card template and the principal's signature are part of the school's report settings.
 */
final class ReportDetailsService
{
    public const GROUPS = ['affective' => 'Behaviour', 'psychomotor' => 'Skills'];
    public const DEFAULT_TRAITS = [
        'affective' => ['Punctuality', 'Neatness', 'Politeness', 'Honesty', 'Attentiveness', 'Relationship with others', 'Self-control'],
        'psychomotor' => ['Handwriting', 'Sports and games', 'Drawing and painting', 'Crafts', 'Musical skills', 'Verbal fluency'],
    ];
    public const SCALE = [5 => 'Excellent', 4 => 'Very good', 3 => 'Good', 2 => 'Fair', 1 => 'Poor'];
    public const TEMPLATES = [
        'modern' => ['Modern', 'Clean lines in the school colour.'],
        'classic' => ['Classic', 'Traditional bordered report sheet with serif headings.'],
        'compact' => ['Compact', 'Smaller type, fits 15+ subjects on one page.'],
    ];
    public const MAX_TRAITS = 12;
    public const MAX_DAYS = 366;

    public function __construct(private readonly Database $database)
    {
    }

    private function t(string $table): string
    {
        return $this->database->tablePrefix() . $table;
    }

    // ---- Settings -----------------------------------------------------------------------------

    /** @return array{affective: list<array{key:string,label:string}>, psychomotor: list<array{key:string,label:string}>} */
    public static function traits(array $settings): array
    {
        $out = [];
        foreach (array_keys(self::GROUPS) as $group) {
            $list = $settings['traits'][$group] ?? null;
            $out[$group] = is_array($list) ? self::cleanTraits($list) : self::parseTraits(implode("\n", self::DEFAULT_TRAITS[$group]));
        }
        return $out;
    }

    /** One trait per line (or comma separated) -> [{key, label}]; duplicates and empty lines dropped, at most MAX_TRAITS. */
    public static function parseTraits(string $text): array
    {
        $rows = [];
        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $line) {
            $rows[] = ['label' => $line];
        }
        return self::cleanTraits($rows);
    }

    /** @param list<mixed> $rows @return list<array{key:string,label:string}> */
    private static function cleanTraits(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $label = mb_substr(trim((string) preg_replace('/\s+/', ' ', preg_replace('/[<>{}]/', '', strip_tags((string) (is_array($row) ? ($row['label'] ?? '') : $row))))), 0, 40);
            $key = self::key($label);
            if ($label === '' || $key === '' || isset($out[$key])) {
                continue;
            }
            $out[$key] = ['key' => $key, 'label' => $label];
            if (count($out) >= self::MAX_TRAITS) {
                break;
            }
        }
        return array_values($out);
    }

    /** Stable key of a trait: its name in lower case ("Self-control" -> "self_control"). */
    public static function key(string $label): string
    {
        return substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_'), 0, 30);
    }

    public static function template(array $settings): string
    {
        return array_key_exists((string) ($settings['template'] ?? ''), self::TEMPLATES) ? (string) $settings['template'] : 'modern';
    }

    /** Which parts the report card shows (all on unless the school turned them off). @return array{affective:bool, psychomotor:bool, attendance:bool} */
    public static function sections(array $settings): array
    {
        return [
            'affective' => ($settings['show_affective'] ?? true) !== false,
            'psychomotor' => ($settings['show_psychomotor'] ?? true) !== false,
            'attendance' => ($settings['show_attendance'] ?? true) !== false,
        ];
    }

    // ---- Entries ------------------------------------------------------------------------------

    /**
     * @param list<int> $studentIds
     * @return array<int, array{ratings: array<string,int>, present: ?int, opened: ?int, teacher_comment: ?string}>
     */
    public function entries(int $schoolId, int $termId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        try {
            $st = $this->database->connection()->prepare('SELECT student_id, ratings, days_present, days_opened, teacher_comment FROM ' . $this->t('report_remarks') . '
                WHERE school_id = ? AND term_id = ? AND student_id IN (' . implode(',', array_fill(0, count($studentIds), '?')) . ')');
            $st->execute([$schoolId, $termId, ...$studentIds]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return []; // database update not applied yet: the report card simply shows no ratings or attendance
        }
        $out = [];
        foreach ($rows as $r) {
            $ratings = json_decode((string) $r['ratings'], true);
            $out[(int) $r['student_id']] = [
                'ratings' => is_array($ratings) ? array_map('intval', array_filter($ratings, static fn ($v) => is_int($v) && $v >= 1 && $v <= 5)) : [],
                'present' => $r['days_present'] !== null ? (int) $r['days_present'] : null,
                'opened' => $r['days_opened'] !== null ? (int) $r['days_opened'] : null,
                'teacher_comment' => $r['teacher_comment'] !== null ? (string) $r['teacher_comment'] : null,
            ];
        }
        return $out;
    }

    /** True once the database update for ratings and attendance has been applied. */
    public function available(): bool
    {
        try {
            $this->database->connection()->query('SELECT ratings, days_present, days_opened FROM ' . $this->t('report_remarks') . ' LIMIT 1');
            return true;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Check typed attendance. Blank = not recorded.
     *
     * @param array<int|string, mixed> $present studentId => days present
     * @param list<int> $studentIds the class
     * @return array{opened: ?int, present: array<int, ?int>, errors: array<string,string>}
     */
    public static function checkAttendance(string $opened, array $present, array $studentIds, array $names): array
    {
        $errors = [];
        $openedN = null;
        $opened = trim($opened);
        if ($opened !== '') {
            if (!ctype_digit($opened) || (int) $opened > self::MAX_DAYS) {
                $errors['opened'] = 'Times the school opened must be a whole number up to ' . self::MAX_DAYS . '.';
            } else {
                $openedN = (int) $opened;
            }
        }
        $out = [];
        foreach ($studentIds as $sid) {
            $v = trim((string) ($present[$sid] ?? ''));
            if ($v === '') {
                $out[$sid] = null;
                continue;
            }
            if (!ctype_digit($v) || (int) $v > self::MAX_DAYS) {
                $errors['p' . $sid] = ($names[$sid] ?? 'A student') . ': “' . mb_substr($v, 0, 8) . '” is not a whole number of days.';
            } elseif ($openedN !== null && (int) $v > $openedN) {
                $errors['p' . $sid] = ($names[$sid] ?? 'A student') . ': ' . $v . ' days present is more than the ' . $openedN . ' times the school opened.';
            } else {
                $out[$sid] = (int) $v;
            }
        }
        return ['opened' => $openedN, 'present' => $out, 'errors' => $errors];
    }

    /**
     * Check typed ratings for one group. Blank = not rated.
     *
     * @param array<int|string, mixed> $input studentId => [trait key => "1".."5"]
     * @param list<array{key:string,label:string}> $traits
     * @return array{ratings: array<int, array<string, ?int>>, errors: array<string,string>}
     */
    public static function checkRatings(array $input, array $traits, array $studentIds, array $names): array
    {
        $errors = [];
        $out = [];
        foreach ($studentIds as $sid) {
            $row = is_array($input[$sid] ?? null) ? $input[$sid] : [];
            foreach ($traits as $t) {
                $v = trim((string) ($row[$t['key']] ?? ''));
                if ($v === '') {
                    $out[$sid][$t['key']] = null;
                } elseif (in_array($v, ['1', '2', '3', '4', '5'], true)) {
                    $out[$sid][$t['key']] = (int) $v;
                } else {
                    $errors['r' . $sid . '_' . $t['key']] = ($names[$sid] ?? 'A student') . ' · ' . $t['label'] . ': use 1 to 5.';
                }
            }
        }
        return ['ratings' => $out, 'errors' => $errors];
    }

    /** @param array<int, ?int> $present */
    public function saveAttendance(int $schoolId, int $termId, ?int $opened, array $present, int $userId): void
    {
        $this->database->transaction(function () use ($schoolId, $termId, $opened, $present, $userId): void {
            foreach ($present as $sid => $days) {
                $this->upsert($schoolId, $termId, (int) $sid, ['days_present' => $days, 'days_opened' => $opened], $userId);
            }
        });
    }

    /**
     * Ratings of one group; the other group's ratings of the student are kept.
     *
     * @param array<int, array<string, ?int>> $ratings
     */
    public function saveRatings(int $schoolId, int $termId, array $ratings, int $userId): void
    {
        $this->database->transaction(function () use ($schoolId, $termId, $ratings, $userId): void {
            $current = $this->entries($schoolId, $termId, array_map('intval', array_keys($ratings)));
            foreach ($ratings as $sid => $row) {
                $merged = $current[(int) $sid]['ratings'] ?? [];
                foreach ($row as $key => $value) {
                    if ($value === null) {
                        unset($merged[$key]);
                    } else {
                        $merged[$key] = $value;
                    }
                }
                $this->upsert($schoolId, $termId, (int) $sid, ['ratings' => $merged === [] ? null : json_encode($merged)], $userId);
            }
        });
    }

    /** @param array<int, ?string> $comments */
    public function saveTeacherComments(int $schoolId, int $termId, array $comments, int $userId): void
    {
        $this->database->transaction(function () use ($schoolId, $termId, $comments, $userId): void {
            foreach ($comments as $sid => $text) {
                $this->upsert($schoolId, $termId, (int) $sid, ['teacher_comment' => $text], $userId);
            }
        });
    }

    /** Insert or update only the given columns of one student's term row (the others are left as they are). @param array<string, mixed> $values */
    private function upsert(int $schoolId, int $termId, int $studentId, array $values, int $userId): void
    {
        $allowed = ['ratings', 'days_present', 'days_opened', 'teacher_comment'];
        $cols = array_values(array_intersect(array_keys($values), $allowed));
        $sql = 'INSERT INTO ' . $this->t('report_remarks') . ' (school_id, term_id, student_id, ' . implode(', ', $cols) . ', updated_by, updated_at)
            VALUES (?, ?, ?' . str_repeat(', ?', count($cols)) . ', ?, ?) ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn (string $c): string => $c . ' = VALUES(' . $c . ')', $cols)) . ', updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)';
        $params = [$schoolId, $termId, $studentId];
        foreach ($cols as $c) {
            $params[] = $values[$c];
        }
        $this->database->connection()->prepare($sql)->execute([...$params, $userId, gmdate('Y-m-d H:i:s')]);
    }
}
