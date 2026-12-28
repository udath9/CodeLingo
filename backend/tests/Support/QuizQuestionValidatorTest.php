<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\QuizQuestionValidator;
use PHPUnit\Framework\TestCase;

final class QuizQuestionValidatorTest extends TestCase
{
    public function testValidSingleChoice(): void
    {
        $clean = QuizQuestionValidator::validate([
            'type'           => 'mcq_single',
            'prompt_md'      => 'Which keyword defines a class?',
            'points'         => 2,
            'explanation_md' => 'Java uses `class`.',
            'options'        => [
                ['text' => 'class', 'is_correct' => true],
                ['text' => 'struct', 'is_correct' => false],
            ],
        ]);

        $this->assertSame('mcq_single', $clean['type']);
        $this->assertSame(2, $clean['points']);
        $this->assertCount(2, $clean['options']);
        $this->assertSame([], $clean['accepted_answers']);
    }

    public function testSingleChoiceMustHaveExactlyOneCorrectOption(): void
    {
        try {
            QuizQuestionValidator::validate([
                'type'      => 'mcq_single',
                'prompt_md' => 'Pick one.',
                'options'   => [
                    ['text' => 'A', 'is_correct' => true],
                    ['text' => 'B', 'is_correct' => true],
                ],
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('options', $e->fields);
        }
    }

    public function testMultiChoiceRequiresAtLeastOneCorrectOption(): void
    {
        try {
            QuizQuestionValidator::validate([
                'type'      => 'mcq_multi',
                'prompt_md' => 'Pick all that apply.',
                'options'   => [
                    ['text' => 'A', 'is_correct' => false],
                    ['text' => 'B', 'is_correct' => false],
                ],
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('options', $e->fields);
        }
    }

    public function testOutputPredictionRequiresCodeSnippetAndPreservesIndent(): void
    {
        $clean = QuizQuestionValidator::validate([
            'type'             => 'output_prediction',
            'prompt_md'        => 'What does this print?',
            'code_snippet'     => "  int x = 3;\r\n  System.out.println(x);",
            'accepted_answers' => ['3', '3', '   '],
            'case_sensitive'   => true,
        ]);

        $this->assertSame("  int x = 3;\n  System.out.println(x);", $clean['code_snippet']);
        $this->assertSame(['3'], $clean['accepted_answers']);
        $this->assertTrue($clean['case_sensitive']);

        try {
            QuizQuestionValidator::validate([
                'type'             => 'output_prediction',
                'prompt_md'        => 'Missing snippet?',
                'code_snippet'     => '   ',
                'accepted_answers' => ['1'],
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('code_snippet', $e->fields);
        }
    }

    public function testFillBlankRejectsEmptyAcceptedAnswers(): void
    {
        try {
            QuizQuestionValidator::validate([
                'type'             => 'fill_blank',
                'prompt_md'        => 'Fill the blank.',
                'accepted_answers' => ['  ', ''],
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('accepted_answers', $e->fields);
        }
    }
}