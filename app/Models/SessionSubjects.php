<?php
declare(strict_types=1);

namespace ExamCore\Models;

use ExamCore\Core\Model;

/** The subjects each class took in a session, saved when the session closes so the history survives later changes. */
final class SessionSubjects extends Model
{
    /** Save today's class and subject assignments against a session. Safe to repeat; existing rows are kept. @return int rows saved */
    public function snapshot(int $schoolId, int $sessionId): int
    {
        return $this->run('INSERT IGNORE INTO ' . $this->table('session_class_subjects') . ' (school_id, session_id, class_id, class_name, subject_id, subject_name, teacher_id, created_at)
            SELECT cs.school_id, ?, cs.class_id, c.name, cs.subject_id, s.name, cs.teacher_id, ?
            FROM ' . $this->table('class_subjects') . ' cs
            INNER JOIN ' . $this->table('school_classes') . ' c ON c.id = cs.class_id AND c.school_id = cs.school_id
            INNER JOIN ' . $this->table('school_subjects') . ' s ON s.id = cs.subject_id AND s.school_id = cs.school_id
            WHERE cs.school_id = ?', [$sessionId, self::now(), $schoolId]);
    }

    /** @return list<array<string, mixed>> */
    public function forSession(int $schoolId, int $sessionId, ?int $classId = null): array
    {
        return $classId === null
            ? $this->rows('SELECT * FROM ' . $this->table('session_class_subjects') . ' WHERE school_id = ? AND session_id = ? ORDER BY class_name, subject_name', [$schoolId, $sessionId])
            : $this->rows('SELECT * FROM ' . $this->table('session_class_subjects') . ' WHERE school_id = ? AND session_id = ? AND class_id = ? ORDER BY subject_name', [$schoolId, $sessionId, $classId]);
    }

    public function count(int $schoolId, int $sessionId): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->table('session_class_subjects') . ' WHERE school_id = ? AND session_id = ?', [$schoolId, $sessionId]);
    }
}
