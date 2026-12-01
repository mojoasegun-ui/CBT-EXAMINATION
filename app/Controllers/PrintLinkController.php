<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Controller;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Models\School;
use ExamCore\Models\SchoolExam;
use ExamCore\Services\AnswerKeyService;
use ExamCore\Services\PaperService;
use ExamCore\Services\PrintLink;

/**
 * The page a print shop opens from a teacher's WhatsApp link: the question paper (all versions) or the answer sheets,
 * ready to print, no account needed. Never the marking scheme. Expired or altered links show a friendly message.
 */
final class PrintLinkController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $link = PrintLink::read($token) ?? throw new HttpException(404, 'This print link has expired or is not valid. Ask the teacher to send a new one.');
        $school = $this->service(School::class)->find($link['school']);
        $exam = $school !== null ? $this->service(SchoolExam::class)->find($link['school'], $link['exam']) : null;
        if ($school === null || $exam === null || !SchoolExam::isPaper($exam) || in_array($school['status'], ['suspended', 'archived'], true)) {
            throw new HttpException(404, 'This print link is no longer available. Ask the teacher to send a new one.');
        }
        $paper = $this->service(PaperService::class);
        $common = ['school' => $school, 'exam' => $exam, 'back' => null, 'csrfToken' => '', 'flash' => null];
        if ($link['kind'] === 's') {
            return $this->render('school/paper/sheets', $common + ['title' => 'Answer sheets · ' . $exam['title'], 'sheets' => $paper->sheets($exam), 'blank' => false], 'layouts/print');
        }
        if (AnswerKeyService::isKeyOnly($exam)) {
            throw new HttpException(404, 'This test uses the teacher’s own printed question paper; only the answer sheets are printed here.');
        }
        $papers = [];
        $only = strtoupper((string) $request->query('version', 'all'));
        foreach ($paper->versions((int) $exam['school_id'], $exam) as $v => $items) {
            if ($only === 'ALL' || $only === $v) {
                $papers[$v] = $paper->questions($items);
            }
        }
        if ($papers === []) {
            throw new HttpException(404, 'That paper version does not exist.');
        }
        $classes = implode(', ', array_unique(array_column($paper->roster($exam), 'class_name')));
        return $this->render('school/paper/print', $common + [
            'title' => 'Question paper · ' . $exam['title'], 'papers' => $papers, 'theory' => PaperService::theoryQuestions($exam), 'classes' => $classes,
        ], 'layouts/print');
    }
}
