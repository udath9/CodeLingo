<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\QuizGrader;
use PHPUnit\Framework\TestCase;

final class QuizGraderTest extends TestCase
{
    /** @return array<string,mixed> */
    private function question(string $type, array $extra = []): array
    {
        return array_merge([
            'id'               => 1,
            'type'             => $type,
            'points'           => 1,
            'case_sensitive'   => false,
            'accepted_answers' => [],
            'options'          => [],
        ], $extra);
    }

    /** A single-choice question whose correct option id is $id * 10 + 1. */
    private function single(int $id, int $points = 1): array
    {
        return $this->question('mcq_single', [
            'id'      => $id,
            'points'  => $points,
            'options' => [
                ['id' => $id * 10 + 1, 'is_correct' => true],
                ['id' => $id * 10 + 2, 'is_correct' => false],
                ['id' => $id * 10 + 3, 'is_correct' => false],
            ],
        ]);
    }

    /** @return list<array<string,mixed>> */
    private function singles(int $count): array
    {
        $questions = [];
        for ($id = 1; $id <= $count; $id++) {
            $questions[] = $this->single($id);
        }

        return $questions;
    }

    public function testSingleChoice(): void
    {
        $q = $this->single(1);

        $this->assertTrue(QuizGrader::isCorrect($q, 11));
        $this->assertTrue(QuizGrader::isCorrect($q, '11'));
        $this->assertFalse(QuizGrader::isCorrect($q, 12));
        $this->assertFalse(QuizGrader::isCorrect($q, 99));
        $this->assertFalse(QuizGrader::isCorrect($q, null));
        $this->assertFalse(QuizGrader::isCorrect($q, [11]));
        $this->assertFalse(QuizGrader::isCorrect($q, true));
    }

    public function testMultiChoiceIsAllOrNothing(): void
    {
        $q = $this->question('mcq_multi', [
            'options' => [
                ['id' => 20, 'is_correct' => true],
                ['id' => 21, 'is_correct' => true],
                ['id' => 22, 'is_correct' => false],
            ],
        ]);

        $this->assertTrue(QuizGrader::isCorrect($q, [20, 21]));
        $this->assertTrue(QuizGrader::isCorrect($q, [21, 20]));
        $this->assertTrue(QuizGrader::isCorrect($q, [20, '21', 20]));
        $this->assertFalse(QuizGrader::isCorrect($q, [20]));
        $this->assertFalse(QuizGrader::isCorrect($q, [20, 21, 22]));
        $this->assertFalse(QuizGrader::isCorrect($q, []));
        $this->assertFalse(QuizGrader::isCorrect($q, 'x'));
        $this->assertFalse(QuizGrader::isCorrect($q, [20, 'abc']));
    }

    public function testTextAnswersAreTrimmedAndCaseInsensitive(): void
    {
        $q = $this->question('fill_blank', ['accepted_answers' => ['semicolon', ';']]);

        $this->assertTrue(QuizGrader::isCorrect($q, ' ; '));
        $this->assertTrue(QuizGrader::isCorrect($q, 'SEMICOLON'));
        $this->assertFalse(QuizGrader::isCorrect($q, 'colon'));
        $this->assertFalse(QuizGrader::isCorrect($q, ''));
    }

    public function testCaseSensitiveText(): void
    {
        $q = $this->question('fill_blank', ['accepted_answers' => ['String'], 'case_sensitive' => true]);

        $this->assertTrue(QuizGrader::isCorrect($q, 'String'));
        $this->assertFalse(QuizGrader::isCorrect($q, 'string'));
    }

    public function testOutputPredictionIgnoresLineEndingsAndTrailingSpaces(): void
    {
        $q = $this->question('output_prediction', ['accepted_answers' => ["1\n2\n3"]]);

        $this->assertTrue(QuizGrader::isCorrect($q, "1  \r\n2\r\n3\r\n"));
        $this->assertFalse(QuizGrader::isCorrect($q, '1 2 3'));
    }

    public function testBadAnswerTypesAreWrong(): void
    {
        $q = $this->question('fill_blank', ['accepted_answers' => ['a']]);

        $this->assertFalse(QuizGrader::isCorrect($q, null));
        $this->assertFalse(QuizGrader::isCorrect($q, ['a']));
        $this->assertFalse(QuizGrader::isCorrect($q, 5));
        $this->assertFalse(QuizGrader::isCorrect($q, str_repeat('a', 501)));
    }

    public function testGradeCalculatesScoreAndPassMark(): void
    {
        $questions = $this->singles(5);
        $answers = [1 => 11, 2 => 21, 3 => 31, 4 => 42, 5 => 52]; // 3 right, 2 wrong

        $graded = QuizGrader::grade($questions, $answers, 70);

        $this->assertSame(3, $graded['score']);
        $this->assertSame(5, $graded['total']);
        $this->assertSame(60.0, $graded['percent']);
        $this->assertFalse($graded['passed']);
        $this->assertFalse($graded['perfect']);
        $this->assertCount(5, $graded['results']);

        $answers[4] = 41; // now 4 right
        $graded = QuizGrader::grade($questions, $answers, 70);

        $this->assertSame(80.0, $graded['percent']);
        $this->assertTrue($graded['passed']);
    }

    public function testPassMarkBoundary(): void
    {
        $questions = $this->singles(10);

        $sevenRight = [];
        $sixRight = [];
        for ($id = 1; $id <= 10; $id++) {
            $sevenRight[$id] = $id <= 7 ? $id * 10 + 1 : $id * 10 + 2;
            $sixRight[$id] = $id <= 6 ? $id * 10 + 1 : $id * 10 + 2;
        }

        $this->assertTrue(QuizGrader::grade($questions, $sevenRight, 70)['passed']);
        $this->assertFalse(QuizGrader::grade($questions, $sixRight, 70)['passed']);
    }

    public function testPointsAreWeighted(): void
    {
        $questions = [$this->single(1, 3), $this->single(2, 1)];
        $graded = QuizGrader::grade($questions, [1 => 11, 2 => 22], 70); // the 3-point question is right

        $this->assertSame(3, $graded['score']);
        $this->assertSame(4, $graded['total']);
        $this->assertSame(75.0, $graded['percent']);
        $this->assertTrue($graded['passed']);
    }

    public function testUnansweredQuestionsScoreZero(): void
    {
        $graded = QuizGrader::grade($this->singles(3), [], 70);

        $this->assertSame(0, $graded['score']);
        $this->assertFalse($graded['passed']);
        $this->assertFalse($graded['perfect']);
    }
}