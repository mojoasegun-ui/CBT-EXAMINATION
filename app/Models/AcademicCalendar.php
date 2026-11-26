<?php
declare(strict_types=1);

namespace ExamCore\Models;

use ExamCore\Core\Model;

/** Academic sessions (e.g. 2026/2027) and their three terms. */
final class AcademicCalendar extends Model
{
    public const TERM_NAMES = [1 => 'First Term', 2 => 'Second Term', 3 => 'Third Term'];

    /** @return list<array<string, mixed>> sessions newest first, each with 'terms' */
    public function sessions(int $schoolId): array
    {
        $sessions = $this->rows('SELECT * FROM ' . $this->table('academic_sessions') . ' WHERE school_id = ? ORDER BY starts_on DESC', [$schoolId]);
        $terms = $this->rows('SELECT * FROM ' . $this->table('terms') . ' WHERE school_id = ? ORDER BY position', [$schoolId]);
        foreach ($sessions as &$session) {
            $session['terms'] = array_values(array_filter($terms, static fn (array $t): bool => (int) $t['session_id'] === (int) $session['id']));
        }
        return $sessions;
    }

    /** @return array{session: array<string, mixed>|null, term: array<string, mixed>|null} */
    public function current(int $schoolId): array
    {
        $term = $this->row('SELECT t.*, s.name AS session_name FROM ' . $this->table('terms') . ' t
            INNER JOIN ' . $this->table('academic_sessions') . ' s ON s.id = t.session_id
            WHERE t.school_id = ? AND t.is_current = 1 LIMIT 1', [$schoolId]);
        $session = $term === null
            ? $this->row('SELECT * FROM ' . $this->table('academic_sessions') . ' WHERE school_id = ? AND is_current = 1 LIMIT 1', [$schoolId])
            : $this->row('SELECT * FROM ' . $this->table('academic_sessions') . ' WHERE id = ? AND school_id = ?', [$term['session_id'], $schoolId]);
        return ['session' => $session, 'term' => $term];
    }

    /** @return array<string, mixed>|null */
    public function sessionByName(int $schoolId, string $name): ?array
    {
        return $this->row('SELECT * FROM ' . $this->table('academic_sessions') . ' WHERE school_id = ? AND name = ?', [$schoolId, $name]);
    }

    /** @return list<array<string, mixed>> the session's terms in order */
    public function termsOf(int $schoolId, int $sessionId): array
    {
        return $this->rows('SELECT * FROM ' . $this->table('terms') . ' WHERE school_id = ? AND session_id = ? ORDER BY position', [$schoolId, $sessionId]);
    }

    public function sessionExists(int $schoolId, string $name): bool
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->table('academic_sessions') . ' WHERE school_id = ? AND name = ?', [$schoolId, $name]) > 0;
    }

    /**
     * Create a session with its three terms. Term dates follow the usual Nigerian calendar
     * (Sept–Dec, Jan–Apr, Apr–Jul) and can be edited afterwards.
     */
    /** @param array<int, array{0: string, 1: string}>|null $termDates position => [starts, ends]; the usual calendar when omitted */
    public function createSession(int $schoolId, int $startYear, ?array $termDates = null): int
    {
        $now = self::now();
        $dates = $termDates ?? [
            1 => [$startYear . '-09-08', $startYear . '-12-18'],
            2 => [($startYear + 1) . '-01-08', ($startYear + 1) . '-04-10'],
            3 => [($startYear + 1) . '-04-27', ($startYear + 1) . '-07-24'],
        ];
        $id = $this->insertRow('academic_sessions', [
            'school_id' => $schoolId,
            'name' => $startYear . '/' . ($startYear + 1),
            'starts_on' => $termDates === null ? $startYear . '-09-01' : min(array_column($dates, 0)),
            'ends_on' => $termDates === null ? ($startYear + 1) . '-07-31' : max(array_column($dates, 1)),
            'is_current' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach (self::TERM_NAMES as $position => $name) {
            $this->insertRow('terms', [
                'school_id' => $schoolId, 'session_id' => $id, 'position' => $position, 'name' => $name,
                'starts_on' => $dates[$position][0], 'ends_on' => $dates[$position][1], 'is_current' => 0,
            ]);
        }
        return $id;
    }

    public function term(int $schoolId, int $termId): ?array
    {
        return $this->row('SELECT t.*, s.name AS session_name, s.starts_on AS session_starts_on FROM ' . $this->table('terms') . ' t
            INNER JOIN ' . $this->table('academic_sessions') . ' s ON s.id = t.session_id WHERE t.id = ? AND t.school_id = ?', [$termId, $schoolId]);
    }

    /** Kept for callers that only need a yes/no: moves to the term and allows reopening. */
    public function setCurrentTerm(int $schoolId, int $termId): bool
    {
        return $this->activate($schoolId, $termId, true)['ok'];
    }

    /**
     * Make a term the school's single current term, in one transaction. Moving forward closes the term being left;
     * going back to an earlier or closed term is a "reopen" and must be allowed explicitly.
     *
     * @return array{ok: bool, message: string, left: int|null, reopened: bool}
     */
    public function activate(int $schoolId, int $termId, bool $allowReopen = false): array
    {
        return $this->database->transaction(function () use ($schoolId, $termId, $allowReopen): array {
            $terms = $this->table('terms');
            $target = $this->row("SELECT t.*, s.starts_on AS s_start FROM {$terms} t INNER JOIN " . $this->table('academic_sessions') . ' s ON s.id = t.session_id WHERE t.id = ? AND t.school_id = ? FOR UPDATE', [$termId, $schoolId]);
            if ($target === null) {
                return ['ok' => false, 'message' => 'Term not found.', 'left' => null, 'reopened' => false];
            }
            $current = $this->row("SELECT t.*, s.starts_on AS s_start FROM {$terms} t INNER JOIN " . $this->table('academic_sessions') . ' s ON s.id = t.session_id WHERE t.school_id = ? AND t.is_current = 1 LIMIT 1 FOR UPDATE', [$schoolId]);

            $movingBack = $current !== null && [(string) $target['s_start'], (int) $target['position']] < [(string) $current['s_start'], (int) $current['position']];
            $reopening = ($target['status'] === 'closed' && (int) $target['is_current'] === 0) || $movingBack || ($current !== null && (int) $current['id'] === $termId && $target['status'] === 'closed');
            if ($reopening && !$allowReopen) {
                return ['ok' => false, 'message' => 'That term is already closed or is earlier than the current one. Reopening it needs confirmation.', 'left' => null, 'reopened' => false];
            }

            $left = null;
            if ($current !== null && (int) $current['id'] !== $termId) {
                $left = (int) $current['id'];
                $this->run("UPDATE {$terms} SET is_current = 0, status = ?, closed_at = ? WHERE id = ? AND school_id = ?",
                    $movingBack ? ['planned', null, $left, $schoolId] : ['closed', $current['closed_at'] ?? self::now(), $left, $schoolId]);
            }
            $this->run("UPDATE {$terms} SET is_current = 0 WHERE school_id = ? AND id <> ?", [$schoolId, $termId]); // safety: never two
            $this->run("UPDATE {$terms} SET is_current = 1, status = 'active', closed_at = NULL, closed_by = NULL WHERE id = ? AND school_id = ?", [$termId, $schoolId]);
            $sessions = $this->table('academic_sessions');
            $this->run("UPDATE {$sessions} SET is_current = 0, updated_at = ? WHERE school_id = ? AND id <> ?", [self::now(), $schoolId, $target['session_id']]);
            $this->run("UPDATE {$sessions} SET is_current = 1, updated_at = ? WHERE school_id = ? AND id = ?", [self::now(), $schoolId, $target['session_id']]);
            return ['ok' => true, 'message' => $reopening ? 'Term reopened and made current.' : 'Current term updated.', 'left' => $left, 'reopened' => $reopening];
        });
    }

    /** End the current term: scores, exams and comments for it lock until it is reopened. The term stays current so reports still show it. */
    public function closeTerm(int $schoolId, int $termId, int $userId): bool
    {
        return $this->run('UPDATE ' . $this->table('terms') . " SET status = 'closed', closed_at = ?, closed_by = ? WHERE id = ? AND school_id = ? AND status = 'active'",
            [self::now(), $userId, $termId, $schoolId]) > 0;
    }

    /** False once a term is closed. A school with no term yet is never locked. */
    public function isOpen(int $schoolId, ?int $termId): bool
    {
        if ($termId === null) {
            return true;
        }
        return (string) $this->scalar('SELECT status FROM ' . $this->table('terms') . ' WHERE id = ? AND school_id = ?', [$termId, $schoolId]) !== 'closed';
    }

    /** Why these dates are not acceptable, or null when they are fine. */
    public function datesError(int $schoolId, int $termId, ?string $startsOn, ?string $endsOn): ?string
    {
        $term = $this->term($schoolId, $termId);
        if ($term === null) {
            return 'Term not found.';
        }
        if ($term['status'] === 'closed') {
            return 'This term is closed. Reopen it before changing its dates.';
        }
        if ($startsOn === null || $endsOn === null) {
            return $startsOn === $endsOn ? null : 'Give both a start and an end date, or leave both empty.';
        }
        if ($endsOn < $startsOn) {
            return 'The term cannot end before it starts.';
        }
        $clash = $this->row('SELECT name FROM ' . $this->table('terms') . ' WHERE school_id = ? AND session_id = ? AND id <> ? AND starts_on IS NOT NULL AND ends_on IS NOT NULL AND starts_on <= ? AND ends_on >= ? LIMIT 1',
            [$schoolId, $term['session_id'], $termId, $endsOn, $startsOn]);
        return $clash !== null ? 'These dates overlap the ' . $clash['name'] . '.' : null;
    }

    public function updateTermDates(int $schoolId, int $termId, ?string $startsOn, ?string $endsOn): int
    {
        return $this->updateScoped('terms', $schoolId, $termId, ['starts_on' => $startsOn, 'ends_on' => $endsOn], ['starts_on', 'ends_on']);
    }

    public function setNextTermBegins(int $schoolId, int $termId, ?string $date): int
    {
        return $this->updateScoped('terms', $schoolId, $termId, ['next_term_begins_on' => $date], ['next_term_begins_on']);
    }

    // ---- Holidays ----------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function holidays(int $schoolId, ?int $termId = null): array
    {
        return $termId === null
            ? $this->rows('SELECT * FROM ' . $this->table('school_holidays') . ' WHERE school_id = ? ORDER BY starts_on DESC LIMIT 200', [$schoolId])
            : $this->rows('SELECT * FROM ' . $this->table('school_holidays') . ' WHERE school_id = ? AND term_id = ? ORDER BY starts_on', [$schoolId, $termId]);
    }

    public function addHoliday(int $schoolId, string $name, string $startsOn, string $endsOn, ?int $termId): int
    {
        if ($termId !== null && $this->term($schoolId, $termId) === null) {
            $termId = null; // never link a holiday to another school's term
        }
        return $this->insertRow('school_holidays', ['school_id' => $schoolId, 'term_id' => $termId, 'name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'created_at' => self::now()]);
    }

    public function deleteHoliday(int $schoolId, int $holidayId): int
    {
        return $this->run('DELETE FROM ' . $this->table('school_holidays') . ' WHERE id = ? AND school_id = ?', [$holidayId, $schoolId]);
    }

    public function holidayOn(int $schoolId, string $date): ?array
    {
        return $this->row('SELECT * FROM ' . $this->table('school_holidays') . ' WHERE school_id = ? AND starts_on <= ? AND ends_on >= ? LIMIT 1', [$schoolId, $date, $date]);
    }

    /** Term whose dates contain $date, for picking a sensible current term. @return array<string, mixed>|null */
    public function termOn(int $schoolId, string $date): ?array
    {
        return $this->row('SELECT * FROM ' . $this->table('terms') . ' WHERE school_id = ? AND starts_on <= ? AND ends_on >= ? ORDER BY starts_on LIMIT 1', [$schoolId, $date, $date])
            ?? $this->row('SELECT * FROM ' . $this->table('terms') . ' WHERE school_id = ? AND starts_on <= ? ORDER BY starts_on DESC LIMIT 1', [$schoolId, $date]);
    }
}
