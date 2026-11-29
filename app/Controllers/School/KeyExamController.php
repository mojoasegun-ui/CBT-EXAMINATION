<?php
declare(strict_types=1);

namespace ExamCore\Controllers\School;

use DateTimeImmutable;
use DateTimeZone;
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
use ExamCore\Models\SchoolExam;
use ExamCore\Models\SchoolSubject;
use ExamCore\Models\User;
use ExamCore\Services\AnswerKeyService;

/**
 * Answer-key paper test on one page: the teacher's own printed paper, only the correct letters are typed (per version).
 * Saving takes the teacher straight to printing the answer sheets.
 */
final class KeyExamController extends SchoolController
{
    public const RELEASE = ['manual' => 'Only when I release them', 'instant' => 'As soon as each sheet is scanned', 'after_window' => 'The day after the test'];

    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly SchoolExam $exams,
        private readonly SchoolClass $classes,
        private readonly SchoolSubject $subjects,
        private readonly AcademicCalendar $calendar,
        private readonly AnswerKeyService $keys,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null, [
            'title' => '', 'type' => 'test', 'classes' => [], 'subject' => (string) $request->query('subject', ''), 'date' => date('Y-m-d'),
            'question_count' => 20, 'versions' => 1, 'keys' => [], 'theory_max' => 0, 'result_release' => 'manual', 'pass_mark' => 50, 'component' => '',
        ]);
    }

    public function store(Request $request): Response
    {
        return $this->persist($request, null);
    }

    public function edit(Request $request, array $parameters): Response
    {
        $exam = $this->find($parameters);
        $s = $exam['settings'];
        return $this->form($request, $exam, [
            'title' => $exam['title'], 'type' => $exam['type'], 'classes' => $exam['class_ids'], 'subject' => (string) ($exam['papers'][0]['subject'] ?? ''),
            'date' => (new DateTimeImmutable($exam['starts_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d'),
            'question_count' => (int) ($exam['papers'][0]['question_count'] ?? 0), 'versions' => (int) $s['versions'], 'keys' => $this->keys->keys((int) $exam['id']),
            'theory_max' => (int) $s['theory_max'], 'result_release' => (string) $s['result_release'], 'pass_mark' => (int) $s['pass_mark'],
            'component' => (string) ($s['component'] ?? ''),
        ]);
    }

    public function update(Request $request, array $parameters): Response
    {
        return $this->persist($request, (int) $this->find($parameters)['id']);
    }

    // ---- Internals -----------------------------------------------------------------------------

    /** @param array<string, mixed> $values */
    private function form(Request $request, ?array $exam, array $values): Response
    {
        $scanned = $exam !== null ? $this->keys->scannedCount((int) $exam['id']) : 0;
        return $this->page($request, 'school/paper/quick', $this->base($exam === null ? 'Quick paper test' : 'Answer key · ' . $exam['title']) + [
            'exam' => $exam, 'values' => $values, 'scanned' => $scanned,
            'classOptions' => $this->allowedClasses(), 'subjectNames' => array_column($this->subjects->all($this->schoolId(), true), 'name'),
            'types' => SchoolExam::TYPES, 'release' => self::RELEASE, 'max' => AnswerKeyService::MAX_QUESTIONS,
            'assessmentColumns' => $this->assessmentColumns(),
        ]);
    }

    /** @return list<array{key:string, label:string, max:int, exam:bool}> */
    private function assessmentColumns(): array
    {
        return \ExamCore\Services\ResultService::components($this->service(\ExamCore\Services\ResultService::class)->settings($this->tenant->school()));
    }

    private function persist(Request $request, ?int $id): Response
    {
        $in = $this->input($request);
        $back = $id === null ? '/school/exams/quick-paper' : '/school/exams/' . $id . '/answer-key';
        $term = $this->calendar->current($this->schoolId())['term']['id'] ?? null;
        if ($id === null && !$this->calendar->isOpen($this->schoolId(), $term !== null ? (int) $term : null)) {
            return $this->backWithErrors($back, ['title' => 'The current term is closed. Start the next term under Academic year before setting new tests.'], $in);
        }
        $errors = [];
        $title = mb_substr(trim((string) ($in['title'] ?? '')), 0, 160);
        if (mb_strlen($title) < 3) {
            $errors['title'] = 'Give the test a name, e.g. “JSS 2 Mathematics Past Questions”.';
        }
        $classIds = array_values(array_intersect(array_map('intval', is_array($in['classes'] ?? null) ? $in['classes'] : []), array_map('intval', array_column($this->allowedClasses(), 'id'))));
        if ($classIds === []) {
            $errors['classes'] = 'Choose at least one class' . ($this->isAdmin() ? '.' : ' that you teach.');
        }
        $subject = (string) ($in['subject'] ?? '');
        if (!in_array($subject, array_column($this->subjects->all($this->schoolId(), true), 'name'), true)) {
            $errors['subject'] = 'Choose the subject.';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['date'] ?? ''), new DateTimeZone(date_default_timezone_get()));
        if ($date === false) {
            $errors['date'] = 'Choose the date of the test.';
        }
        $check = AnswerKeyService::validateKeys($in, is_array($in['key'] ?? null) ? $in['key'] : []);
        $errors += $check['errors'];
        $theoryMax = max(0, min(100, (int) ($in['theory_max'] ?? 0)));
        if ($errors !== []) {
            return $this->backWithErrors($back, $errors, $in);
        }
        $utc = static fn (DateTimeImmutable $d): string => $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $existing = $id !== null ? $this->exams->find($this->schoolId(), $id) : null;
        $exam = [
            'term_id' => $existing['term_id'] ?? $term, 'title' => $title, 'type' => array_key_exists($in['type'] ?? '', SchoolExam::TYPES) ? $in['type'] : 'test',
            // A paper test happens in class on that day; the window covers the whole day.
            'starts_at' => $utc($date->setTime(0, 0)), 'ends_at' => $utc($date->setTime(23, 59)), 'duration_minutes' => 60,
            'instructions' => $existing['instructions'] ?? null,
            'settings' => [
                'result_release' => array_key_exists($in['result_release'] ?? '', self::RELEASE) ? $in['result_release'] : 'manual',
                'pass_mark' => max(0, min(100, (int) ($in['pass_mark'] ?? 50))), 'theory_max' => $theoryMax, 'theory' => '',
                'component' => in_array((string) ($in['component'] ?? ''), array_column($this->assessmentColumns(), 'key'), true) ? (string) $in['component'] : '',
            ] + ($existing['settings'] ?? []),
        ];
        try {
            $result = $this->keys->save($this->schoolId(), $id, (int) $this->guard->id(), $exam, $subject, $check['count'], $check['keys'], $classIds);
        } catch (HttpException $e) {
            return $this->backWithErrors($back, ['question_count' => $e->getMessage()], $in, $e->getMessage());
        }
        if ($id === null) {
            return $this->redirectTo('/school/exams/' . $result['id'] . '/paper', 'Saved. Next: print the answer sheets, give each student the matching paper, then scan the sheets.');
        }
        return $this->redirectTo('/school/exams/' . $result['id'] . '/paper', $result['regraded'] > 0
            ? 'Answer key saved. ' . $result['regraded'] . ' scanned sheet' . ($result['regraded'] === 1 ? ' was' : 's were') . ' re-marked with the corrected answers.'
            : 'Answer key saved.');
    }

    /** @return array<string, mixed> */
    private function find(array $parameters): array
    {
        $exam = $this->exams->find($this->schoolId(), $this->idParam($parameters)) ?? throw HttpException::notFound('That test could not be found.');
        if (!$this->isAdmin() && (int) $exam['created_by'] !== (int) $this->guard->id()) {
            throw HttpException::forbidden('Only the teacher who created this test or an administrator can change it.');
        }
        if (!AnswerKeyService::isKeyOnly($exam)) {
            throw HttpException::notFound('That exam uses questions from the bank, not an answer key.');
        }
        return $exam;
    }

    /** @return list<array<string, mixed>> admins: every class; teachers: classes they teach or form-teach (same rule as the exam builder) */
    private function allowedClasses(): array
    {
        $all = $this->classes->all($this->schoolId(), true);
        if ($this->isAdmin()) {
            return $all;
        }
        $mine = array_column($this->subjects->forTeacher($this->schoolId(), (int) $this->guard->id()), 'class_id');
        return array_values(array_filter($all, fn ($c) => in_array($c['id'], $mine, false) || (int) $c['class_teacher_id'] === (int) $this->guard->id()));
    }

    private function isAdmin(): bool
    {
        return $this->guard->role() === User::ROLE_SCHOOL_ADMIN;
    }
}
