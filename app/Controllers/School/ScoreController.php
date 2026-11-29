<?php
declare(strict_types=1);

namespace ExamCore\Controllers\School;

use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\Spreadsheet\Spreadsheet;
use ExamCore\Core\TenantContext;
use ExamCore\Core\View;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolSubject;
use ExamCore\Models\User;
use ExamCore\Services\AuditService;
use ExamCore\Services\ResultService;
use ExamCore\Services\ScoreSheetService;
use RuntimeException;

/**
 * Score sheet: type (or import from Excel) the marks of assessments not written on the CBT. CBT columns are filled and locked.
 * Administrators: every class and subject. Subject teachers: their subjects in their classes. Form teachers: every subject of their class.
 */
final class ScoreController extends SchoolController
{
    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly ScoreSheetService $sheets,
        private readonly ResultService $results,
        private readonly SchoolClass $classes,
        private readonly SchoolSubject $subjects,
        private readonly AcademicCalendar $calendar,
        private readonly AuditService $audit,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function index(Request $request): Response
    {
        [$term, $terms] = $this->term((int) $request->query('term', 0));
        $allowed = $this->allowed();
        $classes = array_values(array_filter($this->classes->all($this->schoolId(), true), static fn (array $c): bool => isset($allowed[(int) $c['id']])));
        $classId = (int) $request->query('class', 0);
        if (!isset($allowed[$classId])) {
            $classId = (int) ($classes[0]['id'] ?? 0);
        }
        $subjects = $allowed[$classId] ?? [];
        $subject = (string) $request->query('subject', '');
        if (!in_array($subject, $subjects, true)) {
            $subject = '';
        }
        $grid = null;
        $progress = [];
        $available = $this->sheets->available();
        if ($term !== null && $classId > 0 && $available) {
            $settings = $this->results->settings($this->tenant->school());
            if ($subject !== '') {
                $grid = $this->sheets->grid($this->schoolId(), $classId, (int) $term['id'], $subject, $settings);
            } else {
                foreach ($subjects as $name) { // how far each subject is, for the subject picker
                    $g = $this->sheets->grid($this->schoolId(), $classId, (int) $term['id'], $name, $settings);
                    $cells = count($g['students']) * count($g['columns']);
                    $filled = 0;
                    foreach ($g['students'] as $s) {
                        $filled += count(array_filter($s['cells'], static fn (array $c): bool => $c['value'] !== null));
                    }
                    $progress[$name] = [$filled, $cells];
                }
            }
        }
        return $this->page($request, 'school/scores/index', $this->base('Score sheet') + [
            'terms' => $terms, 'term' => $term, 'classes' => $classes, 'classId' => $classId, 'subjects' => $subjects, 'subject' => $subject,
            'grid' => $grid, 'progress' => $progress, 'available' => $available,
            'open' => $term !== null && $this->calendar->isOpen($this->schoolId(), (int) $term['id']),
        ]);
    }

    public function save(Request $request): Response
    {
        [$term, $classId, $subject, $grid, $back] = $this->target($request);
        $scores = $request->input('scores');
        $check = ScoreSheetService::check($grid, is_array($scores) ? $scores : []);
        if ($check['errors'] !== []) {
            $n = count($check['errors']);
            return $this->backWithErrors($back, $check['errors'], ['scores' => $scores], 'Nothing was saved: ' . $n . ' score' . ($n === 1 ? ' needs' : 's need') . ' fixing (marked in red).');
        }
        return $this->store($term, $classId, $subject, $check['changes'], $back, 'typed');
    }

    public function template(Request $request): Response
    {
        [$term, $classId, $subject, $grid] = $this->target($request);
        [$header, $rows] = ScoreSheetService::sheetRows($grid);
        $class = $this->classes->find($this->schoolId(), $classId);
        $name = preg_replace('/[^A-Za-z0-9]+/', '-', ($class['name'] ?? 'class') . ' ' . $subject . ' ' . $term['name']) . '-scores.xlsx';
        return new Response(Spreadsheet::xlsx($header, $rows, 'Scores'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    public function import(Request $request): Response
    {
        [$term, $classId, $subject, $grid, $back] = $this->target($request);
        $file = $request->file('file');
        if ($file === null) {
            return $this->redirectTo($back, 'Choose the Excel or CSV file first.', 'error');
        }
        if ((int) $file['size'] > 2_097_152) {
            return $this->redirectTo($back, 'That file is too large (2 MB at most).', 'error');
        }
        try {
            $rows = Spreadsheet::read($file['tmp_name'], $file['name']);
        } catch (RuntimeException $e) {
            return $this->redirectTo($back, $e->getMessage(), 'error');
        }
        $read = ScoreSheetService::readSheet($grid, $rows);
        if ($read['input'] === [] && $read['problems'] !== []) {
            return $this->redirectTo($back, $read['problems'][0], 'error');
        }
        $check = ScoreSheetService::check($grid, $read['input'], true);
        if ($check['errors'] !== []) {
            return $this->redirectTo($back, 'Nothing was imported. ' . implode(' ', array_slice(array_values($check['errors']), 0, 5)), 'error');
        }
        $note = [];
        if ($check['skipped'] > 0) {
            $note[] = $check['skipped'] . ' CBT score' . ($check['skipped'] === 1 ? ' was' : 's were') . ' left as marked by the CBT.';
        }
        if ($read['problems'] !== []) {
            $note[] = implode(' ', array_slice($read['problems'], 0, 3));
        }
        return $this->store($term, $classId, $subject, $check['changes'], $back, 'imported', implode(' ', $note));
    }

    // ---- Internals -----------------------------------------------------------------------------

    /** @param list<array{student:int, key:string, score:?float}> $changes */
    private function store(array $term, int $classId, string $subject, array $changes, string $back, string $how, string $note = ''): Response
    {
        if ($changes === []) {
            return $this->redirectTo($back, trim('No scores changed. ' . $note), $note !== '' ? 'warning' : 'success');
        }
        $done = $this->sheets->apply($this->schoolId(), (int) $term['id'], $classId, $subject, $changes, (int) $this->guard->id());
        $class = $this->classes->find($this->schoolId(), $classId);
        $parts = [];
        if ($done['saved'] > 0) {
            $parts[] = $done['saved'] . ' score' . ($done['saved'] === 1 ? '' : 's') . ' ' . ($how === 'imported' ? 'imported' : 'saved');
        }
        if ($done['cleared'] > 0) {
            $parts[] = $done['cleared'] . ' cleared';
        }
        $summary = ucfirst(implode(', ', $parts));
        $this->audit->record('scores.' . $how, $summary . ' · ' . $subject . ' · ' . ($class['name'] ?? '') . ' · ' . $term['name'], 'class', $classId, schoolId: $this->schoolId());
        return $this->redirectTo($back, trim($summary . '. ' . $note), $note !== '' ? 'warning' : 'success');
    }

    /** @return array{0: array, 1: int, 2: string, 3: array, 4: string} term, class, subject, grid, page to return to — after every permission check */
    private function target(Request $request): array
    {
        [$term] = $this->term((int) $request->input('term', $request->query('term', 0)));
        $classId = (int) $request->input('class', $request->query('class', 0));
        $subject = (string) $request->input('subject', $request->query('subject', ''));
        $allowed = $this->allowed();
        if ($term === null || !in_array($subject, $allowed[$classId] ?? [], true)) {
            throw HttpException::forbidden('You can only enter scores for the classes and subjects you teach.');
        }
        if (!$this->sheets->available()) {
            throw new HttpException(503, 'The score sheet needs a database update. Ask the platform owner to apply it.');
        }
        $back = '/school/scores?' . http_build_query(['term' => $term['id'], 'class' => $classId, 'subject' => $subject]);
        if ($request->method() === 'POST' && !$this->calendar->isOpen($this->schoolId(), (int) $term['id'])) {
            throw HttpException::forbidden('This term is closed, so its scores are locked. An administrator can reopen it under Academic year.');
        }
        $grid = $this->sheets->grid($this->schoolId(), $classId, (int) $term['id'], $subject, $this->results->settings($this->tenant->school()));
        return [$term, $classId, $subject, $grid, $back];
    }

    /** @return array<int, list<string>> class id => subjects this person may enter scores for */
    private function allowed(): array
    {
        $schoolId = $this->schoolId();
        $all = array_column($this->subjects->all($schoolId, true), 'name');
        $offered = function (int $classId) use ($schoolId, $all): array {
            $names = array_column($this->subjects->forClass($schoolId, $classId), 'name');
            return $names !== [] ? $names : $all; // a class without its own subject list can use every subject
        };
        $out = [];
        $me = (int) $this->guard->id();
        $admin = $this->guard->role() === User::ROLE_SCHOOL_ADMIN;
        foreach ($this->classes->all($schoolId, true) as $c) {
            if ($admin || (int) ($c['class_teacher_id'] ?? 0) === $me) {
                $out[(int) $c['id']] = $offered((int) $c['id']);
            }
        }
        if (!$admin) {
            foreach ($this->subjects->forTeacher($schoolId, $me) as $a) {
                $out[(int) $a['class_id']] ??= [];
                if (!in_array($a['subject_name'], $out[(int) $a['class_id']], true)) {
                    $out[(int) $a['class_id']][] = (string) $a['subject_name'];
                }
            }
        }
        foreach ($out as &$names) {
            sort($names);
        }
        return $out;
    }

    /** @return array{0: ?array, 1: list<array>} chosen term (default: current) and all terms */
    private function term(int $want): array
    {
        $terms = [];
        foreach ($this->calendar->sessions($this->schoolId()) as $session) {
            foreach ($session['terms'] as $t) {
                $terms[] = $t + ['session_name' => $session['name']];
            }
        }
        $current = $this->calendar->current($this->schoolId())['term'];
        foreach ($terms as $t) {
            if ($want > 0 ? (int) $t['id'] === $want : $current !== null && (int) $t['id'] === (int) $current['id']) {
                return [$t, $terms];
            }
        }
        return [$terms[0] ?? null, $terms];
    }
}
