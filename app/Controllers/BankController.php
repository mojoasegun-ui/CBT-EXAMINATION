<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\ImageUpload;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\TenantContext;
use ExamCore\Core\View;
use ExamCore\Models\BankQuestion;
use ExamCore\Models\SchoolSubject;
use ExamCore\Models\User;
use ExamCore\Services\PracticeSetService;
use ExamCore\Services\QuestionBankService;
use RuntimeException;

/** Question bank for a school (/school/bank) and the platform bank (/console/bank). */
final class BankController extends PortalController
{
    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf,
        private readonly BankQuestion $bank,
        private readonly QuestionBankService $service,
        private readonly SchoolSubject $subjects,
        private readonly ImageUpload $images,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf);
    }

    public function index(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $f = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80),
            'subject' => (string) $request->query('subject', ''),
            'status' => array_key_exists((string) $request->query('status'), BankQuestion::STATUSES) ? (string) $request->query('status') : '',
            'difficulty' => array_key_exists((string) $request->query('difficulty'), BankQuestion::DIFFICULTIES) ? (string) $request->query('difficulty') : '',
            'author' => $request->query('mine') === '1' ? (int) $this->guard->id() : null,
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->bank->search($schoolId, $f, $page);
        return $this->page($request, 'bank/index', $this->base($area, 'Question bank') + [
            'rows' => $result['rows'], 'total' => $result['total'], 'pageNumber' => $page, 'perPage' => 25, 'filters' => $f,
            'health' => $this->bank->health($schoolId), 'subjectList' => $this->subjectList($schoolId),
            'inReview' => $this->bank->countByStatus($schoolId, 'review'),
            'practice' => $schoolId === null ? $this->service(PracticeSetService::class)->stats() : null,
        ]);
    }

    public function create(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        return $this->page($request, 'bank/form', $this->base($area, 'New question') + $this->formData($schoolId) + ['question' => null]);
    }

    public function store(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $check = $this->service->validate($schoolId, $this->input($request), $this->allowedSubjects($schoolId));
        $duplicate = $check['errors'] === [] ? $this->bank->duplicateOf($schoolId, $check['data']['fingerprint']) : null;
        if ($duplicate !== null && $request->input('allow_duplicate') !== '1') {
            $check['errors']['body'] = 'This question already exists in the bank (#' . $duplicate['id'] . '). Tick “Save anyway” if it is intentional.';
        }
        if ($check['errors'] !== []) {
            return $this->backWithErrors('/' . $area . '/bank/create', $check['errors'], $this->input($request));
        }
        $status = $request->input('intent') === 'submit' ? ($this->canPublish($schoolId) ? 'published' : 'review') : 'draft';
        $id = $this->service->create($schoolId, (int) $this->guard->id(), $check['data'], $status);
        if ($status === 'review') {
            $this->askForReview($schoolId, 1);
        }
        $this->handleImage($request, $schoolId, $id, null);
        $next = $request->input('after') === 'another' ? '/' . $area . '/bank/create?subject=' . rawurlencode($check['data']['subject']) . '&topic=' . rawurlencode((string) $check['data']['topic']) : '/' . $area . '/bank/' . $id;
        return $this->redirectTo($next, trim(['draft' => 'Saved as a draft.', 'review' => 'Saved and sent for review.', 'published' => 'Saved and published.'][$status] . ' ' . $this->toPractice($schoolId, $id)));
    }

    /** Most questions one quick form can hold. */
    public const QUICK_MAX = 20;

    /** Add up to 20 questions at once: subject and details set once, then question, options A–D and a tap on the right letter. */
    public function quickForm(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        return $this->page($request, 'bank/quick', $this->base($area, 'Add many questions') + $this->formData($schoolId) + ['max' => self::QUICK_MAX]);
    }

    /**
     * Same checks as one question (validate, duplicates, review rule), plus duplicates inside the batch. Empty cards are skipped.
     * All or nothing: if any card has a problem nothing is saved and every card comes back with its text, so nothing is lost.
     */
    public function quickStore(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $in = $this->input($request);
        $back = '/' . $area . '/bank/quick';
        $shared = array_intersect_key($in, array_flip(['subject', 'topic', 'level', 'difficulty']));
        $rows = is_array($in['q'] ?? null) ? array_slice($in['q'], 0, self::QUICK_MAX, true) : [];
        $errors = [];
        $valid = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $row = array_map(static fn ($v) => is_string($v) ? trim($v) : '', array_intersect_key($row, array_flip(['body', 'a', 'b', 'c', 'd', 'answer'])));
            if (implode('', $row) === '' || implode('', array_diff_key($row, ['answer' => 1])) === '') {
                continue; // an untouched card
            }
            $n = (int) $i + 1;
            $check = $this->service->validate($schoolId, $shared + [
                'body' => $row['body'] ?? '', 'option_a' => $row['a'] ?? '', 'option_b' => $row['b'] ?? '', 'option_c' => $row['c'] ?? '', 'option_d' => $row['d'] ?? '',
                'correct_option' => $row['answer'] ?? '',
            ], $this->allowedSubjects($schoolId));
            if (isset($check['errors']['subject'])) {
                return $this->backWithErrors($back, ['subject' => $check['errors']['subject']], $in, 'Choose the subject at the top first.');
            }
            $problem = $check['errors'] !== [] ? (string) reset($check['errors']) : null;
            if ($problem === null && isset($seen[$check['data']['fingerprint']])) {
                $problem = 'This is the same as question ' . $seen[$check['data']['fingerprint']] . ' above.';
            }
            if ($problem === null && ($dup = $this->bank->duplicateOf($schoolId, $check['data']['fingerprint'])) !== null) {
                $problem = 'Already in the question bank (#' . $dup['id'] . ').';
            }
            if ($problem !== null) {
                $errors['q' . $i] = 'Question ' . $n . ': ' . $problem;
                continue;
            }
            $seen[$check['data']['fingerprint']] = $n;
            $valid[] = $check['data'];
        }
        if ($errors !== []) {
            return $this->backWithErrors($back, $errors, $in, 'Nothing was saved: ' . count($errors) . ' question' . (count($errors) === 1 ? ' needs' : 's need') . ' fixing (marked in red).');
        }
        if ($valid === []) {
            return $this->backWithErrors($back, [], $in, 'Type at least one question, its options and tap the correct letter.');
        }
        $status = $request->input('intent') === 'draft' ? 'draft' : ($this->canPublish($schoolId) ? 'published' : 'review');
        $this->service(\ExamCore\Core\Database::class)->transaction(function () use ($valid, $schoolId, $status): void {
            foreach ($valid as $data) {
                $this->service->create($schoolId, (int) $this->guard->id(), $data, $status);
            }
        });
        if ($status === 'review') {
            $this->askForReview($schoolId, count($valid));
        }
        $n = count($valid);
        $word = $n . ' ' . $valid[0]['subject'] . ' question' . ($n === 1 ? '' : 's');
        return $this->redirectTo('/' . $area . '/bank?subject=' . rawurlencode($valid[0]['subject']), [
            'published' => $word . ' saved and published. They can be used in exams straight away.',
            'review' => $word . ' saved and sent for review.',
            'draft' => $word . ' saved as drafts.',
        ][$status]);
    }

    public function edit(Request $request, array $parameters): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $question = $this->find($schoolId, $parameters);
        return $this->page($request, 'bank/form', $this->base($area, 'Question #' . $question['id']) + $this->formData($schoolId) + [
            'question' => $question, 'canEdit' => $this->canEdit($question), 'canReview' => $this->canReview(),
        ]);
    }

    public function update(Request $request, array $parameters): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $question = $this->find($schoolId, $parameters);
        if (!$this->canEdit($question)) {
            throw HttpException::forbidden('Only the author (before publishing) or a reviewer can edit this question.');
        }
        $check = $this->service->validate($schoolId, $this->input($request), $this->allowedSubjects($schoolId));
        $duplicate = $check['errors'] === [] ? $this->bank->duplicateOf($schoolId, $check['data']['fingerprint'], (int) $question['id']) : null;
        if ($duplicate !== null && $request->input('allow_duplicate') !== '1') {
            $check['errors']['body'] = 'Another question (#' . $duplicate['id'] . ') has the same text. Tick “Save anyway” if it is intentional.';
        }
        if ($check['errors'] !== []) {
            return $this->backWithErrors('/' . $area . '/bank/' . $question['id'], $check['errors'], $this->input($request));
        }
        // Editing a published question as a non-reviewer is blocked above; reviewers keep it published.
        $this->bank->update($schoolId, (int) $question['id'], $check['data']);
        $this->handleImage($request, $schoolId, (int) $question['id'], $question['image_path']);
        return $this->redirectTo('/' . $area . '/bank/' . $question['id'], trim('Question saved. ' . $this->toPractice($schoolId, (int) $question['id'])));
    }

    public function transition(Request $request, array $parameters): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $question = $this->find($schoolId, $parameters);
        $action = (string) $request->input('action', '');
        if ($action === 'submit' && !$this->canEdit($question)) {
            throw HttpException::forbidden();
        }
        // School turned question review off: a teacher's "submit" publishes straight away.
        $direct = $action === 'submit' && !$this->canReview() && $this->canPublish($schoolId);
        try {
            $message = $direct
                ? $this->service->transition($schoolId, (int) $question['id'], 'approve', true, (int) $this->guard->id())
                : $this->service->transition($schoolId, (int) $question['id'], $action, $this->canReview(), (int) $this->guard->id(), trim((string) $request->input('note', '')));
            if ($action === 'submit' && !$direct) {
                $this->askForReview($schoolId, 1);
            }
            // The author hears back when someone else approves or returns their question.
            $author = (int) ($question['created_by'] ?? 0);
            if ($schoolId !== null && in_array($action, ['approve', 'reject'], true) && $author > 0 && $author !== (int) $this->guard->id()) {
                $note = trim((string) $request->input('note', ''));
                $this->service(\ExamCore\Services\ExamRulesService::class)->notifyUser($author, $schoolId, 'approval',
                    $action === 'approve' ? 'Question approved' : 'Question sent back',
                    $action === 'approve' ? 'Your ' . $question['subject'] . ' question is published and ready for exams.' : 'Your ' . $question['subject'] . ' question needs changes' . ($note !== '' ? ': ' . mb_substr($note, 0, 120) : '.'),
                    '/school/bank/' . $question['id']);
            }
        } catch (RuntimeException $exception) {
            return $this->redirectTo('/' . $area . '/bank/' . $question['id'], $exception->getMessage(), 'error');
        }
        $message = trim($message . ' ' . $this->toPractice($schoolId, (int) $question['id']));
        $back = (string) $request->input('back', '');
        return $this->redirectTo($back === 'review' ? '/' . $area . '/bank?status=review' : '/' . $area . '/bank/' . $question['id'], $message);
    }

    public function delete(Request $request, array $parameters): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $question = $this->find($schoolId, $parameters);
        if ($question['status'] === 'published' || !$this->canEdit($question)) {
            return $this->redirectTo('/' . $area . '/bank/' . $question['id'], 'Published questions are archived, not deleted, so past results stay correct.', 'error');
        }
        $this->bank->delete($schoolId, (int) $question['id']);
        $this->images->delete($question['image_path'], $this->imageDir($schoolId));
        return $this->redirectTo('/' . $area . '/bank', 'Question deleted.', 'warning');
    }

    // ---- Import --------------------------------------------------------------------------------

    public function importForm(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        return $this->page($request, 'bank/import', $this->base($area, 'Import questions') + ['subjectList' => $this->subjectList($schoolId), 'result' => $this->session->pull('import_result'),
            'pasteText' => (string) $this->session->pull('paste_text', ''), 'tab' => $request->query('tab') === 'paste' ? 'paste' : 'file',
            'subject' => (string) $request->query('subject', '')]);
    }

    public function template(Request $request): Response
    {
        return new Response($this->service->template((string) $request->query('subject', '')), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="question-import-template.xlsx"',
        ]);
    }

    public function import(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $file = $request->file('file');
        $paste = trim((string) $request->input('paste', ''));
        $pasting = $file === null && $paste !== '';
        $back = '/' . $area . '/bank/import' . ($pasting ? '?tab=paste' : '');
        if ($file === null && !$pasting) {
            return $this->redirectTo($back, $request->input('mode') === 'paste' ? 'Paste your questions into the box first.' : 'Choose an Excel or CSV file.', 'error');
        }
        $status = $request->input('status') === 'published' && $this->canPublish($schoolId) ? 'published' : ($request->input('status') === 'draft' ? 'draft' : 'review');
        $source = array_key_exists((string) $request->input('source'), BankQuestion::SOURCES) ? (string) $request->input('source') : 'teacher';
        try {
            $result = $pasting
                ? $this->service->importPaste($schoolId, (int) $this->guard->id(), mb_substr($paste, 0, 400_000), $this->allowedSubjects($schoolId), (string) $request->input('subject', ''), $status, $source)
                : $this->service->import($schoolId, (int) $this->guard->id(), $file['tmp_name'], $file['name'], $this->allowedSubjects($schoolId), (string) $request->input('subject', ''), $status, $source);
        } catch (RuntimeException $exception) {
            if ($pasting) {
                $this->session->flash('paste_text', mb_substr($paste, 0, 60_000)); // keep what they pasted so they can fix it
            }
            return $this->redirectTo($back, $exception->getMessage(), 'error');
        }
        if ($status === 'review' && $result['created'] > 0) {
            $this->askForReview($schoolId, $result['created']);
        }
        $this->session->flash('import_result', $result + ['pasted' => $pasting]);
        if ($pasting && $result['errors'] !== []) {
            $this->session->flash('paste_text', mb_substr($paste, 0, 60_000));
        }
        $noun = $pasting ? 'question' : 'row';
        return $this->redirectTo($back, sprintf('%d question(s) imported, %d duplicate(s) skipped, %d %s(s) need fixing.', $result['created'], $result['duplicates'], count($result['errors']), $noun),
            $result['created'] > 0 ? 'success' : 'warning');
    }

    // ---- Passages -------------------------------------------------------------------------------

    public function passages(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        return $this->page($request, 'bank/passages', $this->base($area, 'Passages') + ['passages' => $this->bank->passages($schoolId), 'subjectList' => $this->subjectList($schoolId)]);
    }

    public function savePassage(Request $request): Response
    {
        [$schoolId, $area] = $this->scope($request);
        $subject = trim((string) $request->input('subject', ''));
        $title = mb_substr(trim((string) $request->input('title', '')), 0, 160);
        $body = trim((string) $request->input('body', ''));
        $allowed = $this->allowedSubjects($schoolId);
        if ($title === '' || mb_strlen($body) < 20 || $subject === '' || ($allowed !== null && !in_array($subject, $allowed, true))) {
            return $this->backWithErrors('/' . $area . '/bank/passages', [], $this->input($request), 'Choose a subject and give the passage a title and at least 20 characters of text.');
        }
        $id = (int) $request->input('id', 0);
        $this->bank->savePassage($schoolId, (int) $this->guard->id(), $id > 0 && $this->bank->passage($schoolId, $id) ? $id : null, $subject, $title, mb_substr($body, 0, 60000));
        return $this->redirectTo('/' . $area . '/bank/passages', 'Passage saved. Link questions to it from the question form.');
    }

    // ---- Platform bank for schools ------------------------------------------------------------

    public function platform(Request $request): Response
    {
        $this->requirePlatformAccess();
        $f = ['q' => mb_substr(trim((string) $request->query('q', '')), 0, 80), 'subject' => (string) $request->query('subject', ''), 'status' => 'published'];
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->bank->search(null, $f, $page);
        return $this->page($request, 'bank/platform', $this->base('school', 'Platform question bank') + [
            'rows' => $result['rows'], 'total' => $result['total'], 'pageNumber' => $page, 'perPage' => 25, 'filters' => $f, 'subjectList' => $this->bank->subjects(null),
        ]);
    }

    /** Copy chosen platform questions into the school's bank (as drafts, subject must exist in the school). */
    public function copy(Request $request): Response
    {
        $this->requirePlatformAccess();
        $schoolId = $this->service(TenantContext::class)->id();
        $allowed = $this->allowedSubjects($schoolId);
        $copied = $skipped = 0;
        foreach (array_slice(is_array($request->input('ids')) ? $request->input('ids') : [], 0, 200) as $id) {
            $source = $this->bank->find(null, (int) $id);
            if ($source === null || $source['status'] !== 'published' || !in_array($source['subject'], $allowed, true) || $this->bank->duplicateOf($schoolId, (string) $source['fingerprint']) !== null) {
                $skipped++;
                continue;
            }
            $this->bank->create($schoolId, (int) $this->guard->id(), ['status' => 'draft'] + array_diff_key($source, array_flip(['status', 'passage_id', 'image_path', 'review_note', 'reviewed_by', 'reviewed_at'])));
            $copied++;
        }
        return $this->redirectTo('/school/bank/platform', sprintf('Copied %d question(s) into your bank as drafts%s.', $copied, $skipped ? ', skipped ' . $skipped . ' (already copied or subject not offered)' : ''));
    }
    /** Console: make practice sets for every subject that has enough published platform questions. */
    public function practiceRefresh(Request $request): Response
    {
        [$schoolId] = $this->scope($request);
        if ($schoolId !== null) {
            throw HttpException::forbidden();
        }
        @set_time_limit(120);
        $made = $this->service(PracticeSetService::class)->build();
        return $this->redirectTo('/console/bank', $made > 0 ? "Public practice updated: {$made} new practice set(s) are live." : 'Public practice is up to date. Subjects need at least 15 published A–D questions to get practice sets.');
    }

    /** Platform bank only: a published question tagged WAEC/NECO/JAMB + year goes straight into that public practice set. */
    private function toPractice(?int $schoolId, int $id): string
    {
        if ($schoolId !== null) {
            return '';
        }
        $question = $this->bank->find(null, $id);
        if ($question === null || $question['status'] !== 'published') {
            return '';
        }
        try {
            return $this->service(PracticeSetService::class)->place($question)['message'];
        } catch (\Throwable $e) {
            $this->service(\ExamCore\Core\Logger::class)->log('error', 'Public practice placement failed.', ['id' => $id, 'message' => $e->getMessage()]);
            return 'It could not be added to public practice right now; press “Update public practice” later.';
        }
    }

    // ---- Helpers --------------------------------------------------------------------------------

    /** @return array{0: int|null, 1: string} */
    private function scope(Request $request): array
    {
        return str_starts_with($request->path(), '/console') ? [null, 'console'] : [$this->service(TenantContext::class)->id(), 'school'];
    }

    private function base(string $area, string $title): array
    {
        $schoolId = $area === 'school' ? $this->service(TenantContext::class)->id() : null;
        return ['area' => $area, 'title' => $title, 'canReview' => $this->canReview(), 'canPublish' => $this->canPublish($schoolId), 'userId' => (int) $this->guard->id()];
    }

    private function canReview(): bool
    {
        return in_array($this->guard->role(), [User::ROLE_OWNER, User::ROLE_SCHOOL_ADMIN, User::ROLE_REVIEWER], true);
    }

    /** Reviewers always; teachers too when the school turned question review off (Exam rules). */
    private function canPublish(?int $schoolId): bool
    {
        return $this->canReview() || ($schoolId !== null && $this->service(\ExamCore\Services\ExamRulesService::class)->canPublishQuestions($schoolId, (string) $this->guard->role()));
    }

    /** Tell the school's admins and reviewers that questions are waiting. */
    private function askForReview(?int $schoolId, int $count): void
    {
        if ($schoolId === null || $this->canReview()) {
            return;
        }
        $who = (string) ($this->guard->user()['name'] ?? 'A teacher');
        $this->service(\ExamCore\Services\ExamRulesService::class)->notifyAdmins($schoolId, 'approval', 'Questions to review',
            $who . ' sent ' . $count . ' question' . ($count === 1 ? '' : 's') . ' for review. Tap to check them.', '/school/bank?status=review', true);
    }

    /** @param array<string, mixed> $question */
    private function canEdit(array $question): bool
    {
        return $this->canReview() || ((int) $question['created_by'] === (int) $this->guard->id() && in_array($question['status'], ['draft', 'review'], true));
    }

    /** @return list<string>|null null = any subject (platform bank) */
    private function allowedSubjects(?int $schoolId): ?array
    {
        return $schoolId === null ? null : array_column($this->subjects->all($schoolId, true), 'name');
    }

    /** @return list<string> */
    private function subjectList(?int $schoolId): array
    {
        return $this->allowedSubjects($schoolId) ?? array_values(array_unique([...$this->bank->subjects(null),
            'English Language', 'Mathematics', 'Physics', 'Chemistry', 'Biology', 'Economics', 'Government', 'Literature in English', 'Geography', 'Civic Education', 'Agricultural Science', 'Commerce', 'Financial Accounting', 'Further Mathematics', 'Christian Religious Studies']));
    }

    /** @return array<string, mixed> */
    private function formData(?int $schoolId): array
    {
        return ['subjectList' => $this->subjectList($schoolId), 'passages' => $this->bank->passages($schoolId)];
    }

    private function imageDir(?int $schoolId): string
    {
        return $schoolId === null ? 'uploads/bank' : 'uploads/schools/' . $schoolId . '/questions';
    }

    private function handleImage(Request $request, ?int $schoolId, int $id, ?string $old): void
    {
        $file = $request->file('image');
        if ($request->input('remove_image') === '1' && $old !== null) {
            $this->bank->update($schoolId, $id, ['image_path' => null]);
            $this->images->delete($old, $this->imageDir($schoolId));
        }
        if ($file === null) {
            return;
        }
        $stored = $this->images->store($file, $this->imageDir($schoolId), 'q' . $id, 2_097_152, 16, 4000);
        if ($stored['error'] !== null) {
            $this->flash('Question saved, but the image was not: ' . $stored['error'], 'warning');
            return;
        }
        $this->bank->update($schoolId, $id, ['image_path' => $stored['path']]);
        $this->images->delete($old, $this->imageDir($schoolId));
    }

    private function requirePlatformAccess(): void
    {
        if (!$this->service(TenantContext::class)->hasFeature('global_question_bank')) {
            throw HttpException::forbidden('The platform question bank is included in the Pro and Enterprise plans. Ask your platform provider to upgrade your school.');
        }
    }

    /** @return array<string, mixed> */
    private function find(?int $schoolId, array $parameters): array
    {
        $id = filter_var($parameters['id'] ?? null, FILTER_VALIDATE_INT);
        return ($id ? $this->bank->find($schoolId, $id) : null) ?? throw HttpException::notFound('That question could not be found.');
    }
}
