<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Core\Spreadsheet\Spreadsheet;
use ExamCore\Models\BankQuestion;
use RuntimeException;

/** Writing, reviewing and importing questions. $schoolId null = platform bank. */
final class QuestionBankService
{
    public const MAX_IMPORT = 3000;
    private const HEADERS = [
        'subject' => ['subject'], 'topic' => ['topic'], 'body' => ['question', 'questiontext', 'question_text', 'stem'],
        'option_a' => ['optiona', 'a'], 'option_b' => ['optionb', 'b'], 'option_c' => ['optionc', 'c'], 'option_d' => ['optiond', 'd'], 'option_e' => ['optione', 'e'],
        'correct_option' => ['answer', 'correct', 'correctoption', 'correctanswer', 'key'], 'explanation' => ['explanation', 'solution', 'workings'],
        'difficulty' => ['difficulty'], 'level' => ['level', 'class'], 'exam_body' => ['exambody', 'exam', 'body'], 'year' => ['year'], 'marks' => ['marks', 'mark', 'score'],
    ];

    public function __construct(private readonly Database $database, private readonly BankQuestion $bank, private readonly AuditService $audit)
    {
    }

    /**
     * @param array<string, mixed> $in
     * @param list<string>|null $allowedSubjects null = any subject (platform bank)
     * @return array{errors: array<string, string>, data: array<string, mixed>}
     */
    public function validate(?int $schoolId, array $in, ?array $allowedSubjects): array
    {
        $errors = [];
        $text = static fn (string $k, int $max = 5000): string => mb_substr(trim(str_replace("\r\n", "\n", (string) ($in[$k] ?? ''))), 0, $max);
        $subject = $text('subject', 80);
        if ($subject === '' || ($allowedSubjects !== null && !in_array($subject, $allowedSubjects, true))) {
            $errors['subject'] = 'Choose a subject' . ($allowedSubjects !== null ? ' your school offers.' : '.');
        }
        $body = $text('body');
        if (mb_strlen($body) < 5) {
            $errors['body'] = 'Write the question (at least 5 characters).';
        }
        $options = [];
        foreach (['a', 'b', 'c', 'd', 'e'] as $letter) {
            $options[$letter] = $text('option_' . $letter, 1000);
        }
        if ($options['a'] === '' || $options['b'] === '') {
            $errors['option_a'] = 'At least options A and B are required.';
        }
        foreach (['c' => 'b', 'd' => 'c', 'e' => 'd'] as $letter => $before) {
            if ($options[$letter] !== '' && $options[$before] === '') {
                $errors['option_' . $letter] = 'Fill the options in order without gaps (option ' . strtoupper($before) . ' is empty).';
            }
        }
        $filled = array_keys(array_filter($options, static fn ($v) => $v !== ''));
        if (count(array_unique(array_map('mb_strtolower', array_intersect_key($options, array_flip($filled))))) !== count($filled)) {
            $errors['option_b'] = 'Two options are identical.';
        }
        $answer = strtolower($text('correct_option', 1));
        if (!in_array($answer, $filled, true)) {
            $errors['correct_option'] = 'Choose the correct answer from the filled options.';
        }
        $year = $text('year', 4);
        if ($year !== '' && (!ctype_digit($year) || (int) $year < 1970 || (int) $year > (int) date('Y') + 1)) {
            $errors['year'] = 'Enter a valid year.';
        }
        $marks = $text('marks', 6) === '' ? 1.0 : (float) $text('marks', 6);
        if ($marks <= 0 || $marks > 100) {
            $errors['marks'] = 'Marks must be between 0.5 and 100.';
        }
        $passageId = (int) ($in['passage_id'] ?? 0);
        if ($passageId > 0 && $this->bank->passage($schoolId, $passageId) === null) {
            $errors['passage_id'] = 'Choose a passage from this bank.';
        }
        $pick = static fn (string $k, array $list, string $default): string => array_key_exists($v = $text($k, 20), $list) ? $v : $default;

        return ['errors' => $errors, 'data' => [
            'subject' => $subject, 'topic' => $text('topic', 120) ?: null, 'body' => $body,
            'option_a' => $options['a'], 'option_b' => $options['b'], 'option_c' => $options['c'] ?: null, 'option_d' => $options['d'] ?: null, 'option_e' => $options['e'] ?: null,
            'correct_option' => strtoupper($answer), 'explanation' => $text('explanation') ?: null, 'marks' => $marks,
            'difficulty' => $pick('difficulty', BankQuestion::DIFFICULTIES, 'medium'), 'level' => $pick('level', BankQuestion::LEVELS, 'any'),
            'source' => $pick('source', BankQuestion::SOURCES, 'teacher'), 'exam_body' => $pick('exam_body', BankQuestion::BODIES, '') ?: null,
            'year' => $year === '' ? null : (int) $year, 'passage_id' => $passageId > 0 ? $passageId : null,
            'fingerprint' => self::fingerprint($body),
        ]];
    }

    /** Normalised text hash: catches the same question re-typed with different spacing or case. */
    public static function fingerprint(string $body): string
    {
        return sha1(preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($body)) ?? '');
    }

    /** @param array<string, mixed> $data validated */
    public function create(?int $schoolId, int $userId, array $data, string $status): int
    {
        $id = $this->bank->create($schoolId, $userId, $data + ['status' => $status]);
        $this->audit->record('bank.created', 'Added a ' . $data['subject'] . ' question', 'question', $id, schoolId: $schoolId);
        return $id;
    }

    /**
     * Move a question through the workflow. Teachers submit; reviewers/admins approve or send back.
     */
    public function transition(?int $schoolId, int $id, string $action, bool $canReview, int $userId, string $note = ''): string
    {
        $question = $this->bank->find($schoolId, $id) ?? throw new RuntimeException('Question not found.');
        [$from, $to, $message] = match ($action) {
            'submit' => [['draft'], 'review', 'Sent for review.'],
            'approve' => [['review', 'draft'], 'published', 'Published. It can now be used in exams.'],
            'reject' => [['review', 'published'], 'draft', 'Sent back to the author with your note.'],
            'archive' => [['draft', 'review', 'published'], 'archived', 'Archived. It will not be used in new exams.'],
            'restore' => [['archived'], 'draft', 'Restored as a draft.'],
            default => throw new RuntimeException('Unknown action.'),
        };
        if (in_array($action, ['approve', 'reject', 'archive', 'restore'], true) && !$canReview) {
            throw new RuntimeException('Only reviewers and administrators can do that.');
        }
        $past = ['submit' => 'submitted', 'approve' => 'approved', 'reject' => 'sent back', 'archive' => 'archived', 'restore' => 'restored'][$action];
        if (!in_array($question['status'], $from, true)) {
            throw new RuntimeException('This question is ' . strtolower(BankQuestion::STATUSES[$question['status']]) . ', so it cannot be ' . $past . ' now.');
        }
        $this->bank->update($schoolId, $id, ['status' => $to, 'review_note' => $action === 'reject' ? mb_substr($note, 0, 255) : null]
            + (in_array($action, ['approve', 'reject'], true) ? ['reviewed_by' => $userId, 'reviewed_at' => gmdate('Y-m-d H:i:s')] : []));
        $this->audit->record('bank.' . $action, ucfirst($past) . ' a ' . $question['subject'] . ' question', 'question', $id, schoolId: $schoolId);
        return $message;
    }

    /**
     * Validate and insert questions from a spreadsheet in one transaction.
     *
     * @param list<string>|null $allowedSubjects
     * @return array{created: int, duplicates: int, errors: list<array{row: int, messages: list<string>}>}
     */
    public function import(?int $schoolId, int $userId, string $path, string $fileName, ?array $allowedSubjects, string $defaultSubject, string $status, string $source): array
    {
        $rows = Spreadsheet::read($path, $fileName);
        if (count($rows) < 2) {
            throw new RuntimeException('The file is empty. Download the template to see the layout.');
        }
        return $this->importRows($schoolId, $userId, $rows, $fileName, $allowedSubjects, $defaultSubject, $status, $source);
    }

    /**
     * Questions pasted as text (from ChatGPT, Word, a website or a spreadsheet). Same checks as a file import.
     *
     * @param list<string>|null $allowedSubjects
     * @return array{created: int, duplicates: int, errors: list<array{row: int, messages: list<string>}>}
     */
    public function importPaste(?int $schoolId, int $userId, string $text, ?array $allowedSubjects, string $defaultSubject, string $status, string $source): array
    {
        $rows = self::parsePaste($text);
        if (count($rows) < 2) {
            throw new RuntimeException('No questions were found in the pasted text. Paste a table with Question, Option A–D and Answer columns, or numbered questions with their options and "Answer: B".');
        }
        // Rows are numbered like questions here: the first question is "row 1".
        return $this->importRows($schoolId, $userId, $rows, 'pasted text', $allowedSubjects, $defaultSubject, $status, $source, 1);
    }

    /**
     * Turn pasted text into rows (first row = headers). Understands, in this order:
     *  - a Markdown table (what ChatGPT shows), with or without the |---| line;
     *  - tab-separated rows (copied from a ChatGPT table on screen, Word, Excel, Google Sheets);
     *  - comma-separated rows with a header line;
     *  - numbered questions: "1. Question", "A. option" (one per line or several on a line), "Answer: B", "Explanation: …".
     *
     * @return list<list<string>>
     */
    public static function parsePaste(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\u{200B}", "\u{FEFF}", "\u{00A0}"], ["\n", "\n", '', '', ' '], $text);
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", trim($text))), static fn (string $l): bool => trim($l) !== ''));
        if ($lines === []) {
            return [];
        }
        $piped = array_filter($lines, static fn (string $l): bool => substr_count($l, '|') >= 2);
        if (count($piped) >= 2 && count($piped) >= count($lines) * 0.6) {
            $rows = [];
            foreach ($piped as $line) {
                $line = trim($line);
                if (preg_match('/^\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?$/', $line)) {
                    continue; // the |---|---| line under the headers
                }
                $rows[] = array_map('trim', explode('|', trim($line, '|')));
            }
            return $rows;
        }
        $tabbed = array_filter($lines, static fn (string $l): bool => str_contains($l, "\t"));
        if (count($tabbed) >= 2 && count($tabbed) >= count($lines) * 0.6) {
            return array_values(array_map(static fn (string $l): array => array_map('trim', explode("\t", $l)), $tabbed));
        }
        if (substr_count($lines[0], ',') >= 2 && preg_match('/question/i', $lines[0])) {
            return array_map(static fn (string $l): array => array_map('trim', str_getcsv($l, ',', '"', '\\')), $lines);
        }
        return self::parseNumbered($lines);
    }

    /** "1. Question / A. x / B. y / Answer: B" blocks into rows. @param list<string> $lines @return list<list<string>> */
    private static function parseNumbered(array $lines): array
    {
        $questions = [];
        $current = null;
        $push = static function () use (&$questions, &$current): void {
            if ($current !== null && trim($current['body']) !== '') {
                $questions[] = $current;
            }
            $current = null;
        };
        foreach ($lines as $raw) {
            // Markdown bold/italics markers, headings and quotes: "**2.** Which…" -> "2. Which…"
            $line = trim(preg_replace('/\*\*|__|^[#>\s]+/u', '', $raw) ?? $raw);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:correct\s+)?(?:answer|ans|key)\s*[:.\-–]\s*\(?([A-Ea-e])\b/iu', $line, $m)) {
                if ($current !== null) {
                    $current['answer'] = strtoupper($m[1]);
                }
                continue;
            }
            if (preg_match('/^(?:correct\s+)?(?:answer|ans|key)\s*[:.\-–]\s*\?/iu', $line)) {
                continue; // "Answer: ?" = not known; the row will ask for it
            }
            if (preg_match('/^(?:explanation|solution|reason)\s*[:.\-–]\s*(.+)$/iu', $line, $m)) {
                if ($current !== null) {
                    $current['explanation'] = trim($m[1]);
                }
                continue;
            }
            // One or more options on the line: "A. 2  B. 4" / "(c) six" / "D) eight"
            if (preg_match('/^\(?([A-Ea-e])[.)]\s+\S/u', $line) && $current !== null) {
                $parts = preg_split('/(?:^|\s{1,})\(?([A-E])[.)]\s+/u', ' ' . $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
                if (count($parts) < 2) { // lower-case single option, e.g. "a) two"
                    preg_match('/^\(?([A-Ea-e])[.)]\s+(.+)$/u', $line, $m);
                    $parts = [strtoupper($m[1]), $m[2]];
                }
                for ($i = 0; $i + 1 < count($parts); $i += 2) {
                    $current['options'][strtoupper(trim($parts[$i]))] = trim($parts[$i + 1]);
                }
                continue;
            }
            if (preg_match('/^(?:q(?:uestion)?\s*)?(\d{1,3})\s*[.):\-]\s*(.+)$/iu', $line, $m)) {
                $push();
                $current = ['body' => trim($m[2]), 'options' => [], 'answer' => '', 'explanation' => ''];
                continue;
            }
            if ($current !== null && $current['options'] === []) {
                $current['body'] .= "\n" . $line; // question text over several lines
            }
        }
        $push();
        if ($questions === []) {
            return [];
        }
        $rows = [['Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Answer', 'Explanation']];
        foreach ($questions as $q) {
            $rows[] = [$q['body'], $q['options']['A'] ?? '', $q['options']['B'] ?? '', $q['options']['C'] ?? '', $q['options']['D'] ?? '', $q['options']['E'] ?? '', $q['answer'], $q['explanation']];
        }
        return $rows;
    }

    /**
     * Validate and insert rows (first row = headers) in one transaction.
     *
     * @param list<list<string>> $rows
     * @param list<string>|null $allowedSubjects
     * @return array{created: int, duplicates: int, errors: list<array{row: int, messages: list<string>}>}
     */
    private function importRows(?int $schoolId, int $userId, array $rows, string $label, ?array $allowedSubjects, string $defaultSubject, string $status, string $source, int $firstRow = 2): array
    {
        if (count($rows) - 1 > self::MAX_IMPORT) {
            throw new RuntimeException('Import at most ' . number_format(self::MAX_IMPORT) . ' questions at a time.');
        }
        $map = [];
        foreach (array_shift($rows) as $i => $title) {
            // "Correct answer (just the letter)" -> "correctanswer"
            $key = strtolower(preg_replace('/[^a-z0-9]/i', '', preg_replace('/\(.*?\)|\[.*?\]/', '', (string) $title) ?? '') ?? '');
            foreach (self::HEADERS as $field => $aliases) {
                if (!isset($map[$field]) && in_array($key, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }
        if (!isset($map['body'], $map['option_a'], $map['correct_option'])) {
            throw new RuntimeException('Columns "Question", "Option A" and "Answer" are required. Download the template.');
        }
        $valid = [];
        $errors = [];
        $seen = [];
        $duplicates = 0;
        foreach ($rows as $index => $row) {
            if (implode('', $row) === '') {
                continue;
            }
            $input = ['source' => $source];
            foreach ($map as $field => $col) {
                $input[$field] = $row[$col] ?? '';
            }
            $input['subject'] = ($input['subject'] ?? '') !== '' ? $input['subject'] : $defaultSubject;
            $input['difficulty'] = strtolower((string) ($input['difficulty'] ?? ''));
            $input['level'] = strtolower((string) ($input['level'] ?? ''));
            $input['exam_body'] = strtoupper((string) ($input['exam_body'] ?? ''));
            $input = self::tidyRow($input);
            $check = $this->validate($schoolId, $input, $allowedSubjects);
            if ($check['errors'] !== []) {
                $errors[] = ['row' => $index + $firstRow, 'messages' => array_values(array_unique($check['errors']))];
                continue;
            }
            $fp = $check['data']['fingerprint'];
            if (isset($seen[$fp]) || $this->bank->duplicateOf($schoolId, $fp) !== null) {
                $duplicates++;
                continue;
            }
            $seen[$fp] = true;
            $valid[] = $check['data'];
        }
        $this->database->transaction(function () use ($schoolId, $userId, $valid, $status): void {
            foreach ($valid as $data) {
                $this->bank->create($schoolId, $userId, $data + ['status' => $status]);
            }
        });
        if ($valid !== []) {
            $this->audit->record('bank.import', 'Imported ' . count($valid) . ' question(s) from ' . $label, meta: ['duplicates' => $duplicates], schoolId: $schoolId);
        }
        return ['created' => count($valid), 'duplicates' => $duplicates, 'errors' => $errors];
    }

    /**
     * Forgiving clean-up of one imported row, before the normal checks:
     *  - question "12. What is…" -> "What is…";  option A "A. 2^5" -> "2^5" (only its own letter is removed);
     *  - answer "B", "b", "(B)", "Option B", "B. 2^5" -> "B"; an answer written out in full is matched to its option.
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public static function tidyRow(array $in): array
    {
        if (isset($in['body'])) {
            $in['body'] = preg_replace('/^\s*(?:q(?:uestion)?\s*)?\d{1,3}\s*[.)]\s+/iu', '', (string) $in['body']) ?? (string) $in['body'];
        }
        foreach (['a', 'b', 'c', 'd', 'e'] as $l) {
            if (isset($in['option_' . $l])) {
                $in['option_' . $l] = preg_replace('/^\s*\(?' . $l . '[.)]\s+/iu', '', (string) $in['option_' . $l]) ?? (string) $in['option_' . $l];
            }
        }
        $answer = trim((string) ($in['correct_option'] ?? ''));
        if (preg_match('/^(?:option\s*)?\(?([A-E])\)?(?:[\s.):\-–].*)?$/isu', $answer, $m)) {
            $in['correct_option'] = strtoupper($m[1]);
        } elseif ($answer !== '') {
            foreach (['a', 'b', 'c', 'd', 'e'] as $l) {
                if (mb_strtolower(trim((string) ($in['option_' . $l] ?? ''))) === mb_strtolower($answer)) {
                    $in['correct_option'] = strtoupper($l);
                    break;
                }
            }
        }
        return $in;
    }

    public function template(string $subject): string
    {
        return Spreadsheet::xlsx(
            ['Subject', 'Topic', 'Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Answer', 'Explanation', 'Difficulty', 'Level', 'Exam Body', 'Year', 'Marks'],
            [
                [$subject ?: 'Mathematics', 'Indices', 'Simplify 2^3 × 2^2', '2^5', '2^6', '4^5', '4^6', '', 'A', 'Add the powers: 2^(3+2) = 2^5 = 32.', 'easy', 'jss', 'WAEC', '', '1'],
                [$subject ?: 'Chemistry', 'Water', 'What is the chemical formula of water?', 'H_2O', 'HO_2', 'H_2O_2', 'OH', '', 'A', 'Two hydrogen atoms bond with one oxygen atom.', 'easy', 'ss', '', '', '1'],
            ],
            'Questions',
        );
    }
}
