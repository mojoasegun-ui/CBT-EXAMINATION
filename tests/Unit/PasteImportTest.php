<?php
declare(strict_types=1);

namespace ExamCore\Tests\Unit;

use ExamCore\Services\QuestionBankService as Q;
use PHPUnit\Framework\TestCase;

/** Pasting questions (from ChatGPT, Word, a website or a spreadsheet) into the question bank. */
final class PasteImportTest extends TestCase
{
    public function testMarkdownTableAsChatGptShowsIt(): void
    {
        $rows = Q::parsePaste(<<<'TXT'
            | Question | Option A | Option B | Option C | Option D | Answer (just the letter) | Explanation |
            |---|---|---|---|---|:-:|---|
            | What is 2 + 2? | 3 | 4 | 5 | 6 | B | Basic addition |
            | Capital of Nigeria? | Lagos | Abuja | Kano | Ibadan | ? | |
            TXT);
        self::assertCount(3, $rows, 'Header + two questions; the |---| line is skipped.');
        self::assertSame('Answer (just the letter)', $rows[0][5]);
        self::assertSame(['What is 2 + 2?', '3', '4', '5', '6', 'B', 'Basic addition'], $rows[1]);
        self::assertSame('?', $rows[2][5]);
    }

    public function testTabSeparatedRowsCopiedFromATableOnScreen(): void
    {
        $rows = Q::parsePaste("Question\tOption A\tOption B\tOption C\tOption D\tAnswer\nWhat is H_2O?\tWater\tSalt\tSugar\tOil\tA\n");
        self::assertSame(['Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Answer'], $rows[0]);
        self::assertSame(['What is H_2O?', 'Water', 'Salt', 'Sugar', 'Oil', 'A'], $rows[1]);
    }

    public function testNumberedQuestionsWithOptionsOnOneOrManyLines(): void
    {
        $rows = Q::parsePaste(<<<'TXT'
            1. What is 2 + 2?
            A. 3   B. 4   C. 5   D. 6
            Answer: B
            Explanation: Basic addition.

            **2.** Which of these is a
            noble gas?
            (a) Oxygen
            (b) Neon
            (c) Nitrogen
            (d) Hydrogen
            Correct answer: b

            Q3) Capital of Nigeria?
            A) Lagos
            B) Abuja
            Answer: ?
            TXT);
        self::assertCount(4, $rows);
        self::assertSame(['What is 2 + 2?', '3', '4', '5', '6', '', 'B', 'Basic addition.'], $rows[1]);
        self::assertSame("Which of these is a\nnoble gas?", $rows[2][0], 'Question text over two lines.');
        self::assertSame(['Oxygen', 'Neon', 'Nitrogen', 'Hydrogen'], array_slice($rows[2], 1, 4));
        self::assertSame('B', $rows[2][6]);
        self::assertSame(['Capital of Nigeria?', 'Lagos', 'Abuja', '', '', '', ''], array_slice($rows[3], 0, 7), 'Unknown answer stays empty, so the check asks for it.');
    }

    public function testNothingRecognisableGivesNoRows(): void
    {
        self::assertSame([], Q::parsePaste("   \n\n "));
        self::assertSame([], Q::parsePaste('Just some notes without any questions.'));
    }

    public function testRowsAreTidiedBeforeTheNormalChecks(): void
    {
        $row = Q::tidyRow(['body' => '12. What is 2^3?', 'option_a' => 'A. 6', 'option_b' => '(b) 8', 'option_c' => 'C) 9', 'option_d' => 'Abuja', 'correct_option' => 'Option B']);
        self::assertSame('What is 2^3?', $row['body']);
        self::assertSame(['6', '8', '9', 'Abuja'], [$row['option_a'], $row['option_b'], $row['option_c'], $row['option_d']]);
        self::assertSame('B', $row['correct_option']);
        foreach (['b' => 'B', '(c)' => 'C', 'D. 8' => 'D', 'B) eight' => 'B'] as $typed => $letter) {
            self::assertSame($letter, Q::tidyRow(['correct_option' => $typed])['correct_option'], (string) $typed);
        }
        self::assertSame('D', Q::tidyRow(['option_a' => 'Lagos', 'option_d' => 'Abuja', 'correct_option' => 'abuja'])['correct_option'], 'An answer written out in full is matched to its option.');
        self::assertSame('Both', Q::tidyRow(['correct_option' => 'Both'])['correct_option'], 'A word that only starts with a letter is not mistaken for that letter.');
        self::assertSame('?', Q::tidyRow(['correct_option' => '?'])['correct_option']);
    }
}
