<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\Enrolment;
use ExamCore\Models\PromotionDecision;
use ExamCore\Models\SchoolClass;

/**
 * Promotion as draft, review, apply. Decisions (promote, repeat, graduate) are saved per student as drafts for the current
 * session; applying moves everyone in one transaction, records each student's outcome in their enrolment history, and the
 * batch can be reversed while the session is still open. Every query is scoped to one school.
 */
final class PromotionService
{
    public const DEFAULT_PASS_MARK = 40.0;

    public function __construct(
        private readonly Database $database,
        private readonly AcademicCalendar $calendar,
        private readonly SchoolClass $classes,
        private readonly Enrolment $enrolments,
        private readonly PromotionDecision $decisions,
        private readonly AuditService $audit,
    ) {
    }

    /** The suggestion shown before a human decides. No results at all counts as a pass: the teacher can overrule it. */
    public static function suggest(?float $average, bool $isFinalClass, float $passMark): string
    {
        if ($average !== null && $average < $passMark) {
            return 'repeat';
        }
        return $isFinalClass ? 'graduate' : 'promote';
    }

    /** @return array{session: array<string, mixed>|null, classes: list<array<string, mixed>>, totals: array<string, int>, undecided: int} */
    public function overview(int $schoolId): array
    {
        $session = $this->calendar->current($schoolId)['session'];
        if ($session === null) {
            return ['session' => null, 'classes' => [], 'totals' => ['promote' => 0, 'repeat' => 0, 'graduate' => 0, 'applied' => 0, 'pending' => 0], 'undecided' => 0];
        }
        $progress = $this->decisions->progress($schoolId, (int) $session['id']);
        $rows = [];
        $undecided = 0;
        foreach ($this->classes->all($schoolId, true) as $class) {
            $total = (int) $class['student_count'];
            $decided = $progress[(int) $class['id']]['decided'] ?? 0;
            $applied = $progress[(int) $class['id']]['applied'] ?? 0;
            $left = max(0, $total - $decided);
            $undecided += $left;
            $rows[] = $class + ['decided' => $decided, 'applied' => $applied, 'left' => $left,
                'state' => $total === 0 && $decided === 0 ? 'empty' : ($applied > 0 && $left === 0 ? 'applied' : ($decided === 0 ? 'todo' : ($left === 0 ? 'ready' : 'partial')))];
        }
        return ['session' => $session, 'classes' => $rows, 'totals' => $this->decisions->totals($schoolId, (int) $session['id']), 'undecided' => $undecided];
    }

    /**
     * Everything the decision page needs for one class, or null when the class is not this school's.
     *
     * @return array{class: array<string, mixed>, session: array<string, mixed>, students: list<array<string, mixed>>, targets: list<array<string, mixed>>, is_final: bool, next_id: int|null}|null
     */
    public function roster(int $schoolId, int $classId, float $passMark): ?array
    {
        $class = $this->classes->find($schoolId, $classId);
        $session = $this->calendar->current($schoolId)['session'];
        if ($class === null || $session === null) {
            return null;
        }
        $next = $this->classes->nextLevel($schoolId, $class);
        $isFinal = $next === null || $class['level'] === SchoolClass::FINAL_LEVEL;
        $saved = $this->decisions->forClass($schoolId, (int) $session['id'], $classId);
        $averages = $this->decisions->averages($schoolId, (int) $session['id']);

        $students = [];
        foreach ($this->decisions->roster($schoolId, $classId) as $student) {
            $id = (int) $student['id'];
            $average = $averages[$id]['avg'] ?? null;
            $suggested = self::suggest($average, $isFinal, $passMark);
            $draft = $saved[$id] ?? null;
            $students[] = $student + [
                'average' => $average, 'exams' => $averages[$id]['n'] ?? 0, 'suggested' => $suggested,
                'decision' => $draft['decision'] ?? $suggested, 'to_class_id' => $draft !== null ? ($draft['to_class_id'] !== null ? (int) $draft['to_class_id'] : null) : ($next['id'] ?? null),
                'saved' => $draft !== null, 'applied' => $draft !== null && $draft['applied_at'] !== null,
            ];
        }
        return ['class' => $class, 'session' => $session, 'students' => $students, 'targets' => $this->targets($schoolId, $class), 'is_final' => $isFinal, 'next_id' => isset($next['id']) ? (int) $next['id'] : null];
    }

    /**
     * Save the drafts shown on a class page.
     *
     * @param array<int|string, mixed> $decisions student id => promote|repeat|graduate
     * @param array<int|string, mixed> $destinations student id => class id (used for "promote")
     * @return array{saved: int, errors: list<string>}
     */
    public function save(int $schoolId, ?int $userId, int $classId, array $decisions, array $destinations): array
    {
        $roster = $this->roster($schoolId, $classId, self::DEFAULT_PASS_MARK);
        if ($roster === null) {
            return ['saved' => 0, 'errors' => ['Class or session not found.']];
        }
        $allowedTargets = array_map(static fn (array $c): int => (int) $c['id'], $roster['targets']);
        $errors = [];
        $saved = 0;
        $this->database->transaction(function () use ($roster, $schoolId, $userId, $classId, $decisions, $destinations, $allowedTargets, &$errors, &$saved): void {
            foreach ($roster['students'] as $student) {
                $id = (int) $student['id'];
                if (!array_key_exists($id, $decisions) && !array_key_exists((string) $id, $decisions)) {
                    continue;
                }
                $decision = (string) ($decisions[$id] ?? $decisions[(string) $id]);
                if (!in_array($decision, PromotionDecision::DECISIONS, true)) {
                    $errors[] = $student['name'] . ': choose promote, repeat or graduate.';
                    continue;
                }
                $to = null;
                if ($decision === 'promote') {
                    $to = (int) ($destinations[$id] ?? $destinations[(string) $id] ?? 0) ?: ($roster['next_id'] ?? 0);
                    if ($to === 0 || !in_array((int) $to, $allowedTargets, true)) {
                        $errors[] = $student['name'] . ': choose a higher class to move to.';
                        continue;
                    }
                } elseif ($decision === 'graduate' && !$roster['is_final']) {
                    $errors[] = $student['name'] . ': only the final class can graduate.';
                    continue;
                }
                if ($student['applied']) {
                    continue; // already applied, reverse the batch first
                }
                $this->decisions->upsert($schoolId, (int) $roster['session']['id'], $id, $classId, $decision, $to !== null ? (int) $to : null, $student['average'], $userId);
                $saved++;
            }
        });
        if ($saved > 0) {
            $this->audit->record('promotion.drafted', 'Saved promotion decisions for ' . $roster['class']['name'], 'class', $classId, ['students' => $saved], $schoolId);
        }
        return ['saved' => $saved, 'errors' => $errors];
    }

    /** @return array{ok: bool, message: string, counts: array<string, int>} */
    public function apply(int $schoolId): array
    {
        $session = $this->calendar->current($schoolId)['session'];
        if ($session === null) {
            return ['ok' => false, 'message' => 'There is no current session.', 'counts' => []];
        }
        $sessionId = (int) $session['id'];
        $batch = $this->decisions->batch($schoolId, $sessionId, false);
        if ($batch === []) {
            return ['ok' => false, 'message' => 'There are no saved decisions to apply yet.', 'counts' => []];
        }
        $counts = ['promote' => 0, 'repeat' => 0, 'graduate' => 0];
        $this->database->transaction(function () use ($schoolId, $sessionId, $batch, &$counts): void {
            $this->enrolments->sync($schoolId); // every student has a record in this session before anyone moves
            foreach ($this->groups($batch) as $group) {
                $ids = $group['students'];
                $this->enrolments->setOutcomes($schoolId, $ids, ['promote' => 'promoted', 'repeat' => 'repeated', 'graduate' => 'graduated'][$group['decision']]);
                if ($group['decision'] === 'promote' && $group['to'] !== null) {
                    $this->moveProfiles($schoolId, $ids, 'class_id = ?, updated_at = ?', [$group['to'], gmdate('Y-m-d H:i:s')], 'class_id = ? AND status = \'active\'', [$group['from']]);
                } elseif ($group['decision'] === 'graduate') {
                    $this->moveProfiles($schoolId, $ids, 'status = \'graduated\', updated_at = ?', [gmdate('Y-m-d H:i:s')], 'class_id = ? AND status = \'active\'', [$group['from']]);
                }
                $counts[$group['decision']] += count($ids);
            }
            $this->decisions->markApplied($schoolId, $sessionId, array_column($batch, 'id'), gmdate('Y-m-d H:i:s'));
            $this->enrolments->sync($schoolId);
        });
        $this->audit->record('promotion.applied', sprintf('Applied promotion: %d promoted, %d repeating, %d graduated', $counts['promote'], $counts['repeat'], $counts['graduate']), 'session', $sessionId, $counts, $schoolId);
        return ['ok' => true, 'message' => sprintf('Done. %d promoted, %d repeating and %d graduated.', $counts['promote'], $counts['repeat'], $counts['graduate']), 'counts' => $counts];
    }

    /** Reverse the applied batch for the current session. @return array{ok: bool, message: string} */
    public function undo(int $schoolId): array
    {
        $session = $this->calendar->current($schoolId)['session'];
        if ($session === null) {
            return ['ok' => false, 'message' => 'There is no current session.'];
        }
        $sessionId = (int) $session['id'];
        $batch = $this->decisions->batch($schoolId, $sessionId, true);
        if ($batch === []) {
            return ['ok' => false, 'message' => 'Nothing has been applied in this session.'];
        }
        $this->database->transaction(function () use ($schoolId, $sessionId, $batch): void {
            foreach ($this->groups($batch) as $group) {
                if ($group['decision'] === 'promote' && $group['to'] !== null) {
                    $this->moveProfiles($schoolId, $group['students'], 'class_id = ?, updated_at = ?', [$group['from'], gmdate('Y-m-d H:i:s')], 'class_id = ? AND status = \'active\'', [$group['to']]);
                } elseif ($group['decision'] === 'graduate') {
                    $this->moveProfiles($schoolId, $group['students'], 'status = \'active\', updated_at = ?', [gmdate('Y-m-d H:i:s')], 'class_id = ? AND status = \'graduated\'', [$group['from']]);
                }
            }
            $this->enrolments->setOutcomes($schoolId, array_map('intval', array_column($batch, 'student_id')), null);
            $this->decisions->markApplied($schoolId, $sessionId, array_column($batch, 'id'), null);
            $this->enrolments->sync($schoolId);
        });
        $this->audit->record('promotion.undone', 'Reversed the applied promotion for ' . $session['name'], 'session', $sessionId, ['students' => count($batch)], $schoolId);
        return ['ok' => true, 'message' => 'The promotion was reversed. Students are back in their classes and the decisions are drafts again.'];
    }

    /** Classes a student can be promoted into: active, and higher than this one. @return list<array<string, mixed>> */
    private function targets(int $schoolId, array $class): array
    {
        return array_values(array_filter($this->classes->all($schoolId, true), static fn (array $c): bool => (int) $c['level_order'] > (int) $class['level_order']));
    }

    /**
     * Group a batch by decision, source class and destination so each group is one set-based update.
     *
     * @param list<array<string, mixed>> $batch
     * @return list<array{decision: string, from: int, to: int|null, students: list<int>}>
     */
    private function groups(array $batch): array
    {
        $groups = [];
        foreach ($batch as $row) {
            $key = $row['decision'] . '|' . $row['from_class_id'] . '|' . ($row['to_class_id'] ?? '');
            $groups[$key] ??= ['decision' => (string) $row['decision'], 'from' => (int) $row['from_class_id'], 'to' => $row['to_class_id'] !== null ? (int) $row['to_class_id'] : null, 'students' => []];
            $groups[$key]['students'][] = (int) $row['student_id'];
        }
        return array_values($groups);
    }

    /**
     * One set-based update of student profiles, in chunks, always limited to this school and to the expected current class.
     *
     * @param list<int> $studentIds
     * @param list<scalar|null> $setParams
     * @param list<scalar|null> $whereParams
     */
    private function moveProfiles(int $schoolId, array $studentIds, string $set, array $setParams, string $where, array $whereParams): void
    {
        $table = $this->database->tablePrefix() . 'student_profiles';
        foreach (array_chunk($studentIds, 200) as $chunk) {
            $this->database->connection()->prepare("UPDATE {$table} SET {$set} WHERE school_id = ? AND {$where} AND user_id IN (" . implode(',', array_fill(0, count($chunk), '?')) . ')')
                ->execute([...$setParams, $schoolId, ...$whereParams, ...$chunk]);
        }
    }
}
