<?php
declare(strict_types=1);

namespace ExamCore\Services;

use DateTimeImmutable;
use ExamCore\Core\Database;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\Enrolment;
use ExamCore\Models\SessionSubjects;

/**
 * End the school year and start the next one, as one safe step: close the old session's terms (freezing their grading rules),
 * save which subjects each class took, close the session, create the next session with sensible dates, make its First Term
 * current and open every student's record in it. Everything is scoped to one school and runs inside a transaction.
 */
final class SessionRolloverService
{
    public function __construct(
        private readonly Database $database,
        private readonly AcademicCalendar $calendar,
        private readonly Enrolment $enrolments,
        private readonly SessionSubjects $subjects,
        private readonly ResultService $results,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * What would happen, and anything the admin should know first. Nothing is changed.
     *
     * @return array{current: array<string, mixed>|null, next_name: string, next_exists: bool, dates: array<int, array{0: string, 1: string}>, checks: list<array{status: string, label: string, detail: string}>, blocked: bool}
     */
    public function preview(int $schoolId): array
    {
        $current = $this->calendar->current($schoolId)['session'];
        $checks = [];
        if ($current === null) {
            $checks[] = ['status' => 'block', 'label' => 'No current session', 'detail' => 'Create and start a session under Academic year first.'];
            return ['current' => null, 'next_name' => '', 'next_exists' => false, 'dates' => [], 'checks' => $checks, 'blocked' => true];
        }

        $startYear = (int) substr((string) $current['name'], 0, 4) + 1;
        $nextName = $startYear . '/' . ($startYear + 1);
        $existing = $this->calendar->sessionByName($schoolId, $nextName);
        $terms = $this->calendar->termsOf($schoolId, (int) $current['id']);

        $open = array_values(array_filter($terms, static fn (array $t): bool => $t['status'] !== 'closed'));
        $checks[] = $open === []
            ? ['status' => 'ok', 'label' => 'All terms are closed', 'detail' => 'Their results and comments are already locked.']
            : ['status' => 'info', 'label' => 'These terms will be closed', 'detail' => implode(', ', array_column($open, 'name')) . '. Their results and comments lock, and their grading rules are saved.'];

        $undecided = (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->t('student_enrolments') . ' WHERE school_id = ? AND session_id = ? AND outcome = \'in_progress\'', [$schoolId, (int) $current['id']]);
        $checks[] = $undecided === 0
            ? ['status' => 'ok', 'label' => 'Every student has an outcome', 'detail' => 'Promotion, repeating or graduation has been recorded.']
            : ['status' => 'block', 'label' => $undecided . ' student(s) have no outcome yet', 'detail' => 'Run the promotion first. If you continue without it, these students are recorded as repeating their class.'];

        $running = (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->t('school_exams') . ' WHERE school_id = ? AND status = \'published\' AND ends_at > ?', [$schoolId, gmdate('Y-m-d H:i:s')]);
        if ($running > 0) {
            $checks[] = ['status' => 'warn', 'label' => $running . ' exam(s) still scheduled or running', 'detail' => 'They belong to the term being closed. Finish or cancel them first.'];
        }
        $noClass = (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->t('student_profiles') . ' WHERE school_id = ? AND class_id IS NULL', [$schoolId]);
        if ($noClass > 0) {
            $checks[] = ['status' => 'warn', 'label' => $noClass . ' student(s) are not in any class', 'detail' => 'Put them in a class so they start the new session properly.'];
        }
        $checks[] = $existing === null
            ? ['status' => 'info', 'label' => 'The ' . $nextName . ' session will be created', 'detail' => 'With three terms. You can adjust the dates below.']
            : ['status' => 'info', 'label' => 'The ' . $nextName . ' session already exists', 'detail' => 'It will be used, with the dates it already has.'];

        return [
            'current' => $current,
            'next_name' => $nextName,
            'next_exists' => $existing !== null,
            'dates' => $existing !== null ? $this->datesOf($schoolId, (int) $existing['id']) : $this->suggestDates($terms, $startYear),
            'checks' => $checks,
            'blocked' => in_array('block', array_column($checks, 'status'), true),
        ];
    }

    /**
     * @param array<int, array{0: string, 1: string}> $dates position => [starts, ends] for the new session (ignored when it exists)
     * @return array{ok: bool, message: string, session: string|null}
     */
    public function run(int $schoolId, array $dates, bool $force = false): array
    {
        $plan = $this->preview($schoolId);
        if ($plan['current'] === null) {
            return ['ok' => false, 'message' => $plan['checks'][0]['detail'], 'session' => null];
        }
        if ($plan['blocked'] && !$force) {
            return ['ok' => false, 'message' => 'Some checks need your decision first. Tick the box to continue anyway, or run the promotion first.', 'session' => null];
        }
        $dates = $dates !== [] ? $dates : $plan['dates']; // callers that do not ask (the promotion flow) get the suggested dates
        if (!$plan['next_exists'] && ($error = $this->datesError($dates)) !== null) {
            return ['ok' => false, 'message' => $error, 'session' => null];
        }

        $closing = $plan['current'];
        $nextName = $plan['next_name'];
        $startYear = (int) substr($nextName, 0, 4);

        $this->database->transaction(function () use ($schoolId, $closing, $nextName, $startYear, $dates, $plan): void {
            $now = gmdate('Y-m-d H:i:s');
            $terms = $this->calendar->termsOf($schoolId, (int) $closing['id']);
            $this->run1('UPDATE ' . $this->t('terms') . ' SET status = \'closed\', closed_at = ? WHERE school_id = ? AND session_id = ? AND status <> \'closed\'', [$now, $schoolId, (int) $closing['id']]);
            foreach ($terms as $term) {
                $this->results->freezeTerm($schoolId, (int) $term['id']); // keeps its own grading rules for ever
            }
            $this->subjects->snapshot($schoolId, (int) $closing['id']);
            $this->enrolments->closeCurrent($schoolId, []); // anyone still undecided is recorded as repeating
            $this->run1('UPDATE ' . $this->t('academic_sessions') . ' SET status = \'closed\', closed_at = ?, updated_at = ? WHERE id = ? AND school_id = ?', [$now, $now, (int) $closing['id'], $schoolId]);

            $next = $this->calendar->sessionByName($schoolId, $nextName);
            $nextId = $next !== null ? (int) $next['id'] : $this->calendar->createSession($schoolId, $startYear, $dates);
            $first = $this->calendar->termsOf($schoolId, $nextId)[0] ?? null;
            if ($first !== null) {
                $this->calendar->activate($schoolId, (int) $first['id'], true);
            }
            $this->enrolments->sync($schoolId);
        });
        $this->audit->record('calendar.rollover', 'Closed ' . $closing['name'] . ' and started ' . $nextName, 'session', (int) $closing['id'], ['forced' => $force], $schoolId);
        return ['ok' => true, 'message' => $closing['name'] . ' is now closed and kept as history. ' . $nextName . ' has started and its First Term is current.', 'session' => $nextName];
    }

    /** @param array<int, array<string, mixed>> $terms the closing session's terms @return array<int, array{0: string, 1: string}> */
    public function suggestDates(array $terms, int $startYear): array
    {
        $defaults = [
            1 => [$startYear . '-09-08', $startYear . '-12-18'],
            2 => [($startYear + 1) . '-01-08', ($startYear + 1) . '-04-10'],
            3 => [($startYear + 1) . '-04-27', ($startYear + 1) . '-07-24'],
        ];
        $out = [];
        foreach ($defaults as $position => $fallback) {
            $term = null;
            foreach ($terms as $t) {
                if ((int) $t['position'] === $position) {
                    $term = $t;
                }
            }
            $out[$position] = ($term !== null && !empty($term['starts_on']) && !empty($term['ends_on']))
                ? [$this->plusYear((string) $term['starts_on']), $this->plusYear((string) $term['ends_on'])]
                : $fallback;
        }
        return $out;
    }

    /** @param array<int, array{0: string, 1: string}> $dates @return string|null why the dates cannot be used */
    public function datesError(array $dates): ?string
    {
        $previousEnd = null;
        foreach ([1, 2, 3] as $position) {
            [$start, $end] = $dates[$position] ?? ['', ''];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $end)) {
                return 'Give a start and an end date for every term.';
            }
            if ($end < $start) {
                return 'Term ' . $position . ' cannot end before it starts.';
            }
            if ($previousEnd !== null && $start <= $previousEnd) {
                return 'Term ' . $position . ' must start after Term ' . ($position - 1) . ' ends.';
            }
            $previousEnd = $end;
        }
        return null;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function datesOf(int $schoolId, int $sessionId): array
    {
        $out = [];
        foreach ($this->calendar->termsOf($schoolId, $sessionId) as $t) {
            $out[(int) $t['position']] = [(string) ($t['starts_on'] ?? ''), (string) ($t['ends_on'] ?? '')];
        }
        return $out;
    }

    private function plusYear(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('+1 year')->format('Y-m-d');
    }

    private function t(string $name): string
    {
        return $this->database->tablePrefix() . $name;
    }

    /** @param list<scalar|null> $params */
    private function run1(string $sql, array $params): void
    {
        $this->database->connection()->prepare($sql)->execute($params);
    }

    /** @param list<scalar|null> $params */
    private function scalar(string $sql, array $params): mixed
    {
        $st = $this->database->connection()->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    }
}
