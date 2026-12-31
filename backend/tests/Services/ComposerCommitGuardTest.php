<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\ComposerCommitGuard;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\LanguageProfileRegistry;
use PHPUnit\Framework\TestCase;

final class ComposerCommitGuardTest extends TestCase
{
    public function testAllowsSavingUnverifiedDraftBundle(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');
        $draft = [
            'lesson' => [
                'title'      => 'Intro to Variables',
                'content_md' => '## Variables\n\nVariables store values in memory.',
                'xp_reward'  => 15,
            ],
            'quiz' => [
                'title'        => 'Variables Quiz',
                'pass_percent' => 70,
                'questions'    => [
                    [
                        'type'      => 'mcq_single',
                        'prompt_md' => 'Which stores a whole number?',
                        'options'   => [
                            ['text' => 'int', 'is_correct' => true],
                            ['text' => 'String', 'is_correct' => false],
                        ],
                        'points' => 5,
                    ],
                ],
            ],
            'exercise' => [
                'title'              => 'Echo Input',
                'instructions_md'    => 'Read one integer from stdin and print it back.',
                'starter_code'       => 'public class Main {}',
                'reference_solution' => null,
                'difficulty'         => 'easy',
                'xp_reward'          => 20,
            ],
            'test_cases' => [
                ['stdin' => "5\n", 'expected_stdout' => null, 'category' => 'typical', 'verified' => false],
            ],
        ];

        $res = ComposerCommitGuard::validate($draft, null, $java, 62, false);

        $this->assertSame('Intro to Variables', $res['lesson']['title']);
        $this->assertSame(5, $res['quiz']['total_marks']);
        $this->assertCount(1, $res['test_cases']);
        $this->assertSame('draft', $res['test_cases'][0]['status']);
        $this->assertSame('', $res['test_cases'][0]['expected_stdout']);
    }

    public function testApprovesVerifiedTestsWhenPublishingCleanBundle(): void
    {
        $python = LanguageProfileRegistry::forSlug('python', 'Python');
        $draft = $this->validFullDraft('python');
        $verification = ['compile_output' => null, 'judge0_language_id' => 71, 'verified_count' => 3];

        $res = ComposerCommitGuard::validate($draft, $verification, $python, 71, true);

        $this->assertSame(10, $res['quiz']['total_marks']);
        $this->assertCount(3, $res['test_cases']);
        foreach ($res['test_cases'] as $tc) {
            $this->assertSame('approved', $tc['status']);
            $this->assertTrue($tc['verified']);
        }
    }

    public function testRejectsMissingLesson(): void
    {
        $this->expectApiError(
            fn () => ComposerCommitGuard::validate(['lesson' => null], null, LanguageProfileRegistry::forSlug('java'), 62, false),
            'missing_lesson'
        );
    }

    public function testRejectsPublishWhenFewerThanThreeTests(): void
    {
        $draft = $this->validFullDraft('java');
        $draft['test_cases'] = array_slice($draft['test_cases'], 0, 2);
        $verification = ['compile_output' => null, 'judge0_language_id' => 62];

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, $verification, LanguageProfileRegistry::forSlug('java'), 62, true),
            'insufficient_tests'
        );
    }

    public function testRejectsPublishWhenVerificationMissingOrWrongLanguage(): void
    {
        $draft = $this->validFullDraft('python');
        $python = LanguageProfileRegistry::forSlug('python');

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, null, $python, 71, true),
            'verification_required'
        );

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, ['compile_output' => null, 'judge0_language_id' => 62], $python, 71, true),
            'verification_required'
        );

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, ['compile_output' => 'SyntaxError', 'judge0_language_id' => 71], $python, 71, true),
            'verification_required'
        );
    }

    public function testRejectsPublishWhenAnyTestIsUnverified(): void
    {
        $draft = $this->validFullDraft('java');
        $draft['test_cases'][2]['verified'] = false;
        $verification = ['compile_output' => null, 'judge0_language_id' => 62];

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, $verification, LanguageProfileRegistry::forSlug('java'), 62, true),
            'unverified_tests'
        );
    }

    public function testRejectsPublishWithEmptyQuizOrMissingReference(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');
        $draft = $this->validFullDraft('java');
        $draft['quiz']['questions'] = [];
        $verification = ['compile_output' => null, 'judge0_language_id' => 62];

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft, $verification, $java, 62, true),
            'empty_quiz'
        );

        $draft2 = $this->validFullDraft('java');
        $draft2['exercise']['reference_solution'] = '   ';

        $this->expectApiError(
            fn () => ComposerCommitGuard::validate($draft2, $verification, $java, 62, true),
            'missing_reference'
        );
    }

    /** @return array<string,mixed> */
    private function validFullDraft(string $slug): array
    {
        $solution = $slug === 'python'
            ? "n = int(input())\nprint(n * 2)"
            : 'public class Main { public static void main(String[] a) { } }';

        return [
            'lesson' => [
                'title'      => 'Doubling Numbers',
                'content_md' => '## Doubling\n\nMultiply the input integer by two.',
                'xp_reward'  => 20,
            ],
            'quiz' => [
                'title'        => 'Doubling Quiz',
                'pass_percent' => 70,
                'questions'    => [
                    [
                        'type'      => 'mcq_single',
                        'prompt_md' => 'What is 4 * 2?',
                        'options'   => [
                            ['text' => '8', 'is_correct' => true],
                            ['text' => '6', 'is_correct' => false],
                        ],
                        'points' => 10,
                    ],
                ],
            ],
            'exercise' => [
                'title'              => 'Double It',
                'instructions_md'    => 'Read integer n and print n * 2.',
                'starter_code'       => $solution,
                'reference_solution' => $solution,
                'difficulty'         => 'easy',
                'xp_reward'          => 25,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 262144,
            ],
            'test_cases' => [
                ['stdin' => "2\n", 'expected_stdout' => '4', 'category' => 'typical', 'verified' => true],
                ['stdin' => "0\n", 'expected_stdout' => '0', 'category' => 'boundary', 'verified' => true],
                ['stdin' => "-5\n", 'expected_stdout' => '-10', 'category' => 'edge', 'verified' => true],
            ],
        ];
    }

    private function expectApiError(callable $fn, string $expectedCode): void
    {
        try {
            $fn();
            $this->fail("Expected ApiException({$expectedCode})");
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame($expectedCode, $e->errorCode);
        }
    }
}