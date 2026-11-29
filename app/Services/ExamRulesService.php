<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Models\User;
use PDO;
use Throwable;

/**
 * A school's exam rules (School settings > Exam rules), and the approval requests they create.
 *
 *  - exam_approval   : teachers' exams wait for an admin's approval before students see them (default off: unchanged behaviour)
 *  - question_review : teachers' questions wait for review before they can be used (default on: unchanged behaviour)
 *
 * Read separately from the school record and with safe defaults, so pages keep working even before the migration runs.
 */
final class ExamRulesService
{
    public const DEFAULTS = ['exam_approval' => false, 'question_review' => true, 'reminders' => true];

    /** @var array<int, array<string, bool>> */
    private array $cache = [];

    public function __construct(private readonly Database $database, private readonly PushService $push, private readonly AuditService $audit)
    {
    }

    /** @return array{exam_approval: bool, question_review: bool} */
    public function rules(int $schoolId): array
    {
        if (isset($this->cache[$schoolId])) {
            return $this->cache[$schoolId];
        }
        $saved = [];
        try {
            $st = $this->pdo()->prepare('SELECT exam_rules FROM ' . $this->t('schools') . ' WHERE id = ?');
            $st->execute([$schoolId]);
            $saved = json_decode((string) $st->fetchColumn(), true) ?: [];
        } catch (Throwable) {
            // Column not there yet: behave exactly as before.
        }
        $rules = [];
        foreach (self::DEFAULTS as $key => $default) {
            $rules[$key] = array_key_exists($key, $saved) ? (bool) $saved[$key] : $default;
        }
        return $this->cache[$schoolId] = $rules;
    }

    /** @param array<string, mixed> $rules */
    public function save(int $schoolId, array $rules): void
    {
        $clean = [];
        foreach (self::DEFAULTS as $key => $default) {
            $clean[$key] = (bool) ($rules[$key] ?? $default);
        }
        $this->pdo()->prepare('UPDATE ' . $this->t('schools') . ' SET exam_rules = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($clean), gmdate('Y-m-d H:i:s'), $schoolId]);
        $this->cache[$schoolId] = $clean;
        $this->audit->record('school.exam_rules', 'Exam rules: teachers\' exams ' . ($clean['exam_approval'] ? 'need approval' : 'publish directly')
            . ', teachers\' questions ' . ($clean['question_review'] ? 'need review' : 'publish directly'), 'school', $schoolId, schoolId: $schoolId);
    }

    /** Does this person's exam have to wait for an admin? Admins never wait. */
    public function examNeedsApproval(int $schoolId, string $role): bool
    {
        return $role !== User::ROLE_SCHOOL_ADMIN && $this->rules($schoolId)['exam_approval'];
    }

    /** Can this person publish questions straight away? */
    public function canPublishQuestions(int $schoolId, string $role): bool
    {
        return in_array($role, [User::ROLE_OWNER, User::ROLE_SCHOOL_ADMIN, User::ROLE_REVIEWER], true) || !$this->rules($schoolId)['question_review'];
    }

    // ---- Exam approval requests -------------------------------------------------------------

    public function requestApproval(int $schoolId, array $exam, int $teacherId, string $teacherName): void
    {
        $this->pdo()->prepare('UPDATE ' . $this->t('school_exams') . ' SET approval_requested_at = ?, approval_requested_by = ?, approval_note = NULL, updated_at = ? WHERE id = ? AND school_id = ?')
            ->execute([gmdate('Y-m-d H:i:s'), $teacherId, gmdate('Y-m-d H:i:s'), (int) $exam['id'], $schoolId]);
        $this->audit->record('exam.approval_requested', $teacherName . ' asked to publish “' . $exam['title'] . '”', 'exam', (int) $exam['id'], schoolId: $schoolId);
        $this->notifyAdmins($schoolId, 'approval', 'Approve an exam?', $teacherName . ' wants to publish “' . $exam['title'] . '”. Tap to check and approve.', '/school/exams/' . $exam['id']);
    }

    /** Clear a request (approved, declined, or the teacher edited the exam). */
    public function clearRequest(int $schoolId, int $examId, ?string $note = null): void
    {
        try {
            $this->pdo()->prepare('UPDATE ' . $this->t('school_exams') . ' SET approval_requested_at = NULL, approval_note = ?, updated_at = ? WHERE id = ? AND school_id = ?')
                ->execute([$note !== null ? mb_substr($note, 0, 255) : null, gmdate('Y-m-d H:i:s'), $examId, $schoolId]);
        } catch (Throwable) {
            // before the migration: nothing to clear
        }
    }

    /** @return array{requested_at: ?string, requested_by: ?int, requester: ?string, note: ?string} */
    public function requestOf(int $examId): array
    {
        try {
            $st = $this->pdo()->prepare('SELECT e.approval_requested_at, e.approval_requested_by, e.approval_note, u.name FROM ' . $this->t('school_exams') . ' e
                LEFT JOIN ' . $this->t('users') . ' u ON u.id = e.approval_requested_by WHERE e.id = ?');
            $st->execute([$examId]);
            $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            $r = [];
        }
        return ['requested_at' => $r['approval_requested_at'] ?? null, 'requested_by' => isset($r['approval_requested_by']) ? (int) $r['approval_requested_by'] : null,
            'requester' => $r['name'] ?? null, 'note' => $r['approval_note'] ?? null];
    }

    /** Exams waiting for this school's admin. @return list<array<string, mixed>> */
    public function pending(int $schoolId): array
    {
        try {
            $st = $this->pdo()->prepare('SELECT e.id, e.title, e.starts_at, e.approval_requested_at, u.name AS requester FROM ' . $this->t('school_exams') . ' e
                LEFT JOIN ' . $this->t('users') . ' u ON u.id = e.approval_requested_by
                WHERE e.school_id = ? AND e.status = \'draft\' AND e.approval_requested_at IS NOT NULL ORDER BY e.approval_requested_at LIMIT 50');
            $st->execute([$schoolId]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    /** Push + in-app notice to every active admin (and reviewer, for questions) of the school. */
    public function notifyAdmins(int $schoolId, string $type, string $title, string $body, string $url, bool $includeReviewers = false): void
    {
        try {
            $roles = $includeReviewers ? [User::ROLE_SCHOOL_ADMIN, User::ROLE_REVIEWER] : [User::ROLE_SCHOOL_ADMIN];
            $st = $this->pdo()->prepare('SELECT id FROM ' . $this->t('users') . ' WHERE school_id = ? AND role IN (' . implode(',', array_fill(0, count($roles), '?')) . ') AND status = \'active\'');
            $st->execute([$schoolId, ...$roles]);
            $this->push->notify(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), $schoolId, $type, self::fit($title, 120), self::fit($body, 240), $url);
        } catch (Throwable) {
            // a notification must never block the action
        }
    }

    public function notifyUser(int $userId, int $schoolId, string $type, string $title, string $body, string $url): void
    {
        try {
            $this->push->notify([$userId], $schoolId, $type, self::fit($title, 120), self::fit($body, 240), $url);
        } catch (Throwable) {
        }
    }

    /** Notification columns are short (title 120, body 240): shorten long exam names instead of failing. */
    public static function fit(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)) . '…';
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
