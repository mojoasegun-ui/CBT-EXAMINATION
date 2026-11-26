<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Container;
use ExamCore\Core\Controller;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\View;
use ExamCore\Models\ExamType;
use ExamCore\Models\Subject;
use ExamCore\Services\ExamService;

final class ApiController extends Controller
{
    public function __construct(
        Container $container,
        View $view,
        private readonly ExamService $examService,
        private readonly ExamType $examTypeModel,
        private readonly Subject $subjectModel,
    ) {
        parent::__construct($container, $view);
    }

    public function exams(Request $request): Response
    {
        $typeSlug = $request->query('exam_type');
        if (!is_string($typeSlug) || !preg_match('/^[a-z0-9-]{1,40}$/', $typeSlug)) {
            return Response::json(['error' => 'Choose an exam type.'], 422);
        }
        $examType = $this->examTypeModel->findActiveBySlug($typeSlug);
        if ($examType === null) {
            return Response::json(['error' => 'Exam type is unavailable.'], 404);
        }

        $cache = new \ExamCore\Core\FileCache(dirname(__DIR__, 2) . '/storage/cache');
        $headers = ['Cache-Control' => 'public, max-age=120'];
        $typeId = (int) $examType['id'];
        $subjectSlug = $request->query('subject');
        if ($subjectSlug === null || $subjectSlug === '') {
            $subjects = $cache->remember('catalog-subjects-' . $typeId, 600, fn (): array => $this->examService->listSubjects($typeId));
            return Response::json(['subjects' => $subjects, 'exams' => []], 200, $headers);
        }
        if (!is_string($subjectSlug) || !preg_match('/^[a-z0-9-]{1,60}$/', $subjectSlug)) {
            return Response::json(['error' => 'Choose a subject.'], 422);
        }
        $subject = $this->subjectModel->findActiveBySlug($subjectSlug);
        if ($subject === null) {
            return Response::json(['error' => 'Subject is unavailable.'], 404);
        }

        $subjectId = (int) $subject['id'];
        return Response::json([
            'subjects' => [],
            'exams' => $cache->remember('catalog-exams-' . $typeId . '-' . $subjectId, 600, fn (): array => $this->examService->listExams($typeId, $subjectId)),
        ], 200, $headers);
    }
}