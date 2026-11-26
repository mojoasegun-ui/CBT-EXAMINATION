<?php
declare(strict_types=1);

namespace ExamCore\Controllers\School;

use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\TenantContext;
use ExamCore\Core\View;
use ExamCore\Models\AcademicCalendar;
use ExamCore\Models\AuditLog;
use ExamCore\Models\SchoolClass;
use ExamCore\Models\SchoolSubject;
use ExamCore\Models\Student;
use ExamCore\Models\Teacher;
use ExamCore\Models\User;
use ExamCore\Services\AuditService;
use ExamCore\Services\SchoolSetupService;
use ExamCore\Services\StudentService;

final class DashboardController extends SchoolController
{
    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly AuditService $audit,
        private readonly Student $students,
        private readonly Teacher $teachers,
        private readonly SchoolClass $classes,
        private readonly SchoolSubject $subjects,
        private readonly AcademicCalendar $calendar,
        private readonly AuditLog $auditLogs,
        private readonly SchoolSetupService $setup,
        private readonly StudentService $studentService,
        private readonly \ExamCore\Models\DashboardStats $dash,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function index(Request $request): Response
    {
        $schoolId = $this->schoolId();
        $classes = $this->classes->all($schoolId);
        $staff = $this->teachers->countByRole($schoolId);
        $activeStudents = $this->students->countActive($schoolId);
        $current = $this->calendar->current($schoolId);
        $subjectCount = count($this->subjects->all($schoolId, true));
        $teacherCount = ($staff['teacher'] ?? 0);
        $isAdmin = $this->guard->role() === User::ROLE_SCHOOL_ADMIN;
        $authorId = $isAdmin ? null : (int) $this->guard->id();
        $studentsByClass = array_column(array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'n' => (int) $c['student_count']], $classes), 'n', 'id');

        return $this->page($request, 'school/dashboard', $this->base('Dashboard') + [
            'isAdmin' => $this->guard->role() === User::ROLE_SCHOOL_ADMIN,
            'features' => $this->tenant->features(),
            'needsSetup' => $this->setup->needsSetup($schoolId),
            'stats' => [
                'students' => $activeStudents,
                'teachers' => $teacherCount,
                'classes' => count($classes),
                'subjects' => $subjectCount,
            ],
            'gender' => $this->students->genderSplit($schoolId),
            'classSeries' => array_map(static fn (array $c): array => [
                'label' => (string) $c['name'],
                'short' => str_replace(['Primary ', 'Nursery ', 'JSS ', 'SS '], ['P', 'N', 'J', 'S'], (string) $c['name']),
                'count' => (int) $c['student_count'],
            ], $classes),
            'current' => $current,
            'remaining' => $this->studentService->remainingCapacity($schoolId),
            'checklist' => [
                ['Academic year & current term', $current['term'] !== null, '/school/academic'],
                ['Classes created', $classes !== [], '/school/classes'],
                ['Subjects offered', $subjectCount > 0, '/school/subjects'],
                ['Teachers added', $teacherCount > 0, '/school/teachers/create'],
                ['Students enrolled', $activeStudents > 0, '/school/students/import'],
                ['School logo uploaded', !empty($this->tenant->school()['logo_path']), '/school/settings'],
            ],
            'activity' => $this->auditLogs->search($schoolId, '', 1, 6)['rows'],
            'examCounts' => $this->dash->examCounts($schoolId, $authorId),
            'totals' => $this->dash->schoolTotals($schoolId, $authorId),
            'performance' => $this->dash->performance($schoolId, $authorId, 8),
            'live' => $this->dash->schoolLive($schoolId, $authorId, 4),
            'myStudents' => $isAdmin ? $activeStudents : $this->dash->teacherStudents($schoolId, (int) $this->guard->id()),
            'examStatus' => $this->dash->examStatus($schoolId, $authorId),
            'seriesStarted' => $this->dash->sittingSeries(14, $schoolId, $authorId, 'started'),
            'seriesDone' => $this->dash->sittingSeries(14, $schoolId, $authorId, 'completed'),
            'seriesEnrolled' => $this->dash->enrolledSeries(14, $schoolId),
            'upcoming' => array_slice($this->container->get(\ExamCore\Models\SchoolExam::class)->list($schoolId, 'upcoming', $authorId), 0, 4),
            'topStudents' => $this->dash->topStudents($schoolId, $authorId, 5),
            'photo' => $this->dash->photoCoverage($schoolId),
            'newStudents' => $this->dash->newStudents($schoolId, 7),
            'alerts' => $this->dash->alertSubscribers($schoolId),
            'myClasses' => $isAdmin ? [] : array_map(static fn (array $a): array => $a + ['students' => $studentsByClass[(int) $a['class_id']] ?? 0], $this->subjects->forTeacher($schoolId, (int) $this->guard->id())),
        ]);
    }
                           
    public function stopImpersonating(Request $request): Response
    {
        $schoolId = $this->guard->schoolId();
        $owner = $this->guard->stopImpersonating();
        if ($owner === null) {
            return $this->redirectTo('/console/login', 'Please sign in again.', 'error');
        }
        $this->audit->record('school.impersonate_end', 'Returned to the Owner Console', 'school', $schoolId, [], $schoolId);
        return $this->redirectTo($schoolId === null ? '/console' : '/console/schools/' . $schoolId, 'Back in the Owner Console.');
    }
}
