<?php
declare(strict_types=1);

namespace ExamCore\Models;

use ExamCore\Core\Model;

/** Draft promotion decisions for the current session, one per student, plus the read queries the wizard needs. */
final class PromotionDecision extends Model
{
    public const DECISIONS = ['promote', 'repeat', 'graduate'];

    /** Active students in a class, by name. @return list<array<string, mixed>> */
    public function roster(int $schoolId, int $classId): array
    {
        return $this->rows('SELECT sp.user_id AS id, u.name, sp.admission_no
            FROM ' . $this->table('student_profiles') . ' sp
            INNER JOIN ' . $this->table('users') . ' u ON u.id = sp.user_id AND u.school_id = sp.school_id
            WHERE sp.school_id = ? AND sp.class_id = ? AND sp.status = \'active\' ORDER BY u.name', [$schoolId, $classId]);
    }

    /** Average exam percentage per student in a session, from finished sittings. @return array<int, array{avg: float, n: int}> */
    public function averages(int $schoolId, int $sessionId): array
    {
        $rows = $this->rows('SELECT s.student_id, AVG(s.percent) AS avg_percent, COUNT(*) AS n
            FROM ' . $this->table('exam_sittings') . ' s
            INNER JOIN ' . $this->table('school_exams') . ' e ON e.id = s.exam_id AND e.school_id = s.school_id
            INNER JOIN ' . $this->table('terms') . ' t ON t.id = e.term_id AND t.school_id = s.school_id
            WHERE s.school_id = ? AND t.session_id = ? AND s.status <> \'in_progress\' AND s.percent IS NOT NULL
            GROUP BY s.student_id', [$schoolId, $sessionId]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['student_id']] = ['avg' => round((float) $r['avg_percent'], 2), 'n' => (int) $r['n']];
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> saved decisions for a class, keyed by student id */
    public function forClass(int $schoolId, int $sessionId, int $classId): array
    {
        $out = [];
        foreach ($this->rows('SELECT * FROM ' . $this->table('promotion_decisions') . ' WHERE school_id = ? AND session_id = ? AND from_class_id = ?', [$schoolId, $sessionId, $classId]) as $r) {
            $out[(int) $r['student_id']] = $r;
        }
        return $out;
    }

    /** Save or change a draft. A decision that was already applied is never overwritten. */
    public function upsert(int $schoolId, int $sessionId, int $studentId, int $fromClassId, string $decision, ?int $toClassId, ?float $average, ?int $userId): void
    {
        $this->run('INSERT INTO ' . $this->table('promotion_decisions') . ' (school_id, session_id, student_id, from_class_id, decision, to_class_id, average, decided_by, decided_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                from_class_id = IF(applied_at IS NULL, VALUES(from_class_id), from_class_id),
                decision = IF(applied_at IS NULL, VALUES(decision), decision),
                to_class_id = IF(applied_at IS NULL, VALUES(to_class_id), to_class_id),
                average = IF(applied_at IS NULL, VALUES(average), average),
                decided_by = IF(applied_at IS NULL, VALUES(decided_by), decided_by),
                decided_at = IF(applied_at IS NULL, VALUES(decided_at), decided_at)',
            [$schoolId, $sessionId, $studentId, $fromClassId, $decision, $toClassId, $average, $userId, self::now()]);
    }

    /** Per class: how many students are active, how many have a draft and how many are applied. @return array<int, array{decided: int, applied: int}> */
    public function progress(int $schoolId, int $sessionId): array
    {
        $out = [];
        foreach ($this->rows('SELECT from_class_id, COUNT(*) AS decided, SUM(applied_at IS NOT NULL) AS applied
            FROM ' . $this->table('promotion_decisions') . ' WHERE school_id = ? AND session_id = ? GROUP BY from_class_id', [$schoolId, $sessionId]) as $r) {
            $out[(int) $r['from_class_id']] = ['decided' => (int) $r['decided'], 'applied' => (int) $r['applied']];
        }
        return $out;
    }

    /** @return array{promote: int, repeat: int, graduate: int, applied: int, pending: int} for the session */
    public function totals(int $schoolId, int $sessionId): array
    {
        $r = $this->row('SELECT SUM(decision = \'promote\') AS promote, SUM(decision = \'repeat\') AS repeat_, SUM(decision = \'graduate\') AS graduate,
                SUM(applied_at IS NOT NULL) AS applied, SUM(applied_at IS NULL) AS pending
            FROM ' . $this->table('promotion_decisions') . ' WHERE school_id = ? AND session_id = ?', [$schoolId, $sessionId]) ?? [];
        return ['promote' => (int) ($r['promote'] ?? 0), 'repeat' => (int) ($r['repeat_'] ?? 0), 'graduate' => (int) ($r['graduate'] ?? 0), 'applied' => (int) ($r['applied'] ?? 0), 'pending' => (int) ($r['pending'] ?? 0)];
    }

    /** Drafts waiting to be applied (or, with $applied, the ones already applied). @return list<array<string, mixed>> */
    public function batch(int $schoolId, int $sessionId, bool $applied): array
    {
        return $this->rows('SELECT * FROM ' . $this->table('promotion_decisions') . ' WHERE school_id = ? AND session_id = ? AND applied_at IS ' . ($applied ? 'NOT NULL' : 'NULL') . ' ORDER BY from_class_id, id', [$schoolId, $sessionId]);
    }

    public function markApplied(int $schoolId, int $sessionId, array $ids, ?string $when): int
    {
        if ($ids === []) {
            return 0;
        }
        return $this->run('UPDATE ' . $this->table('promotion_decisions') . ' SET applied_at = ? WHERE school_id = ? AND session_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            [$when, $schoolId, $sessionId, ...array_map('intval', $ids)]);
    }
}
