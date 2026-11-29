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
use ExamCore\Core\TenantContext;
use ExamCore\Core\View;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\User;
use ExamCore\Services\AuditService;
use ExamCore\Services\ReportDetailsService;
use ExamCore\Services\ResultService;

/**
 * Class report entries: what the form teacher adds to each report card (attendance, behaviour and skills ratings, the class
 * teacher's comment), one class at a time. Form teachers see their own classes; administrators see every class.
 */
final class ReportEntryController extends SchoolController
{
    public const TABS = ['attendance' => 'Attendance', 'affective' => 'Behaviour', 'psychomotor' => 'Skills', 'comments' => 'Comments'];

    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly ReportDetailsService $details,
        private readonly ResultService $results,
        private readonly SchoolClass $classes,
        private readonly AcademicCalendar $calendar,
        private readonly AuditService $audit,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function index(Request $request): Response
    {
        [$term, $terms] = $this->term((int) $request->query('term', 0));
        $classes = $this->allowedClasses();
        $classId = (int) $request->query('class', 0);
        if (!in_array($classId, array_map('intval', array_column($classes, 'id')), true)) {
            $classId = (int) ($classes[0]['id'] ?? 0);
        }
        $tab = array_key_exists((string) $request->query('tab', ''), self::TABS) ? (string) $request->query('tab') : 'attendance';
        $available = $this->details->available();
        $students = [];
        $entries = [];
        $settings = $this->results->settings($this->tenant->school());
        if ($term !== null) {
            $settings = $this->results->termSettings((int) $term['id'], $settings);
        }
        if ($term !== null && $classId > 0 && $available) {
            $students = $this->students($classId);
            $entries = $this->details->entries($this->schoolId(), (int) $term['id'], array_map('intval', array_column($students, 'id')));
        }
        $opened = null;
        foreach ($entries as $e) {
            $opened ??= $e['opened']; // the class's "times school opened" (the same for every student)
        }
        $averages = [];
        if ($tab === 'comments' && $students !== []) {
            foreach ($this->results->classSheet($this->schoolId(), $classId, (int) $term['id'], $settings, false)['students'] as $row) {
                $averages[(int) $row['id']] = $row['average'];
            }
        }
        return $this->page($request, 'school/report-entries/index', $this->base('Class report entries') + [
            'terms' => $terms, 'term' => $term, 'classes' => $classes, 'classId' => $classId, 'tab' => $tab, 'students' => $students,
            'entries' => $entries, 'opened' => $opened, 'traits' => ReportDetailsService::traits($settings), 'averages' => $averages,
            'available' => $available, 'open' => $term !== null && $this->calendar->isOpen($this->schoolId(), (int) $term['id']),
        ]);
    }

    public function save(Request $request): Response
    {
        [$term] = $this->term((int) $request->input('term', 0));
        $classId = (int) $request->input('class', 0);
        $tab = array_key_exists((string) $request->input('tab', ''), self::TABS) ? (string) $request->input('tab') : 'attendance';
        if ($term === null || !in_array($classId, array_map('intval', array_column($this->allowedClasses(), 'id')), true)) {
            throw HttpException::forbidden('Only the form teacher of this class or an administrator can fill in its report cards.');
        }
        if (!$this->details->available()) {
            throw new HttpException(503, 'This page needs a database update. Ask the platform owner to apply it.');
        }
        if (!$this->calendar->isOpen($this->schoolId(), (int) $term['id'])) {
            throw HttpException::forbidden('This term is closed, so its report cards are locked. An administrator can reopen it under Academic year.');
        }
        $back = '/school/class-report?' . http_build_query(['term' => $term['id'], 'class' => $classId, 'tab' => $tab]);
        $students = $this->students($classId);
        $ids = array_map('intval', array_column($students, 'id'));
        $names = array_column($students, 'name', 'id');
        $user = (int) $this->guard->id();
        $termId = (int) $term['id'];

        if ($tab === 'attendance') {
            $present = $request->input('present');
            $check = ReportDetailsService::checkAttendance((string) $request->input('opened', ''), is_array($present) ? $present : [], $ids, $names);
            if ($check['errors'] !== []) {
                return $this->backWithErrors($back, $check['errors'], ['opened' => $request->input('opened'), 'present' => $present], 'Nothing was saved: please fix the boxes marked in red.');
            }
            $this->details->saveAttendance($this->schoolId(), $termId, $check['opened'], $check['present'], $user);
            $done = count(array_filter($check['present'], static fn ($v) => $v !== null));
            $message = 'Attendance saved for ' . $done . ' student' . ($done === 1 ? '' : 's') . '.';
        } elseif ($tab === 'comments') {
            $input = $request->input('comment');
            $comments = [];
            foreach ($ids as $sid) {
                $text = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) (is_array($input) ? ($input[$sid] ?? '') : ''))), 0, 400);
                $comments[$sid] = $text === '' ? null : $text;
            }
            $this->details->saveTeacherComments($this->schoolId(), $termId, $comments, $user);
            $message = 'Comments saved. Empty boxes use the automatic comment.';
        } else {
            $settings = $this->results->termSettings($termId, $this->results->settings($this->tenant->school()));
            $ratings = $request->input('rating');
            $check = ReportDetailsService::checkRatings(is_array($ratings) ? $ratings : [], ReportDetailsService::traits($settings)[$tab], $ids, $names);
            if ($check['errors'] !== []) {
                return $this->backWithErrors($back, $check['errors'], ['rating' => $ratings], 'Nothing was saved: ratings must be 1 to 5.');
            }
            $this->details->saveRatings($this->schoolId(), $termId, $check['ratings'], $user);
            $message = self::TABS[$tab] . ' ratings saved.';
        }
        $class = $this->classes->find($this->schoolId(), $classId);
        $this->audit->record('report.' . $tab, self::TABS[$tab] . ' · ' . ($class['name'] ?? '') . ' · ' . $term['name'], 'class', $classId, schoolId: $this->schoolId());
        return $this->redirectTo($back, $message);
    }

    // ---- Internals -----------------------------------------------------------------------------

    /** @return list<array<string, mixed>> classes this person fills report cards for */
    private function allowedClasses(): array
    {
        $all = $this->classes->all($this->schoolId(), true);
        if ($this->guard->role() === User::ROLE_SCHOOL_ADMIN) {
            return $all;
        }
        $me = (int) $this->guard->id();
        return array_values(array_filter($all, static fn (array $c): bool => (int) ($c['class_teacher_id'] ?? 0) === $me));
    }

    /** @return list<array{id:int|string, name:string, admission_no:string}> active students of the class, by name */
    private function students(int $classId): array
    {
        $pdo = $this->service(\ExamCore\Core\Database::class)->connection();
        $p = $this->service(\ExamCore\Core\Database::class)->tablePrefix();
        $st = $pdo->prepare("SELECT u.id, u.name, sp.admission_no FROM {$p}student_profiles sp JOIN {$p}users u ON u.id = sp.user_id
            WHERE sp.school_id = ? AND sp.class_id = ? AND sp.status = 'active' ORDER BY u.name");
        $st->execute([$this->schoolId(), $classId]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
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
