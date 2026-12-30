<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\ComposerVerifier;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\LanguageProfileRegistry;
use PHPUnit\Framework\TestCase;

final class ComposerVerifierTest extends TestCase
{
    public function testFillsExpectedStdoutAndUsesPassedLanguageId(): void
    {
        $python = LanguageProfileRegistry::forSlug('python', 'Python');
        $seenLangId = null;

        $judge = $this->createStub(JudgeClientInterface::class);
        $judge->method('runMany')->willReturnCallback(
            static function (string $code, int $langId, array $stdins, array $limits) use (&$seenLangId): array {
                $seenLangId = $langId;
                return [
                    ['status_id' => 3, 'stdout' => "10\n", 'time' => '0.025', 'memory' => 9216],
                    ['status_id' => 5, 'stdout' => '', 'stderr' => ''],
                ];
            }
        );

        $verifier = new ComposerVerifier($judge, null);
        $draft = [
            'lesson'   => null,
            'quiz'     => null,
            'exercise' => [
                'title'              => 'Double',
                'instructions_md'    => 'Read n and print n * 2.',
                'starter_code'       => 'n = int(input())',
                'reference_solution' => "n = int(input())\nprint(n * 2)",
                'difficulty'         => 'easy',
                'xp_reward'          => 20,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 131072,
            ],
            'test_cases' => [
                ['stdin' => "5\n", 'expected_stdout' => null, 'category' => 'typical', 'reason' => 'Normal input.', 'is_hidden' => false, 'verified' => false],
                ['stdin' => "999\n", 'expected_stdout' => null, 'category' => 'edge', 'reason' => 'Slow input.', 'is_hidden' => true, 'verified' => false],
            ],
        ];

        $res = $verifier->verify($draft, $python, 71, 'beginner');

        $this->assertSame(71, $seenLangId);
        $this->assertFalse($res['verification']['passed']);
        $this->assertSame(1, $res['verification']['verified_count']);
        $this->assertSame(1, $res['verification']['discarded_count']);
        $this->assertSame('timeout', $res['verification']['discarded'][0]['reason']);
        $this->assertCount(1, $res['draft']['test_cases']);
        $this->assertSame('10', $res['draft']['test_cases'][0]['expected_stdout']);
        $this->assertTrue($res['draft']['test_cases'][0]['verified']);
        $this->assertSame(25, $res['draft']['test_cases'][0]['time_ms']);
        $this->assertSame(9216, $res['draft']['test_cases'][0]['memory_kb']);
    }

    public function testCompileErrorTriggersSingleAutoRepairAndReverifies(): void
    {
        $java = LanguageProfileRegistry::forSlug('java', 'Java');

        $judge = $this->createStub(JudgeClientInterface::class);
        $judge->method('runMany')->willReturnOnConsecutiveCalls(
            [['status_id' => 6, 'compile_output' => 'Main.java:3: error: \';\' expected']],
            [['status_id' => 3, 'stdout' => "14\n", 'time_ms' => 42, 'memory_kb' => 32000]]
        );

        $ai = $this->createMock(AiClientInterface::class);
        $ai->method('isConfigured')->willReturn(true);
        $ai->method('model')->willReturn('gemini-test');
        $ai->expects($this->once())
            ->method('generate')
            ->willReturn([
                'text' => json_encode([
                    'reply'   => 'Added the missing semicolon in main.',
                    'changes' => [
                        'exercise' => [
                            'reference_solution' => 'public class Main { public static void main(String[] a) { System.out.println(14); } }',
                        ],
                    ],
                ]),
                'input_tokens'  => 180,
                'output_tokens' => 95,
            ]);

        $verifier = new ComposerVerifier($judge, $ai);
        $draft = [
            'lesson'   => ['title' => 'Keep Me', 'content_md' => '## Untouched', 'xp_reward' => 10],
            'quiz'     => null,
            'exercise' => [
                'title'              => 'Double Seven',
                'instructions_md'    => 'Print the number 14 to standard output.',
                'starter_code'       => 'public class Main {}',
                'reference_solution' => 'public class Main { public static void main(String[] a) { System.out.println(14) } }',
                'difficulty'         => 'easy',
                'xp_reward'          => 25,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 262144,
            ],
            'test_cases' => [
                ['stdin' => '', 'expected_stdout' => null, 'category' => 'typical', 'reason' => 'Single run.', 'is_hidden' => false, 'verified' => false],
            ],
        ];

        $res = $verifier->verify($draft, $java, 62, 'beginner', true);

        $this->assertTrue($res['verification']['passed']);
        $this->assertTrue($res['verification']['repair_attempted']);
        $this->assertTrue($res['verification']['auto_repaired']);
        $this->assertSame('Added the missing semicolon in main.', $res['verification']['repair_summary']);
        $this->assertNull($res['verification']['compile_output']);
        $this->assertSame('14', $res['draft']['test_cases'][0]['expected_stdout']);
        $this->assertSame('Keep Me', $res['draft']['lesson']['title']);
        $this->assertCount(1, $res['ai_logs']);
        $this->assertTrue($res['ai_logs'][0]['response']['repaired']);
    }

    public function testPreservesTestInputsWhenRepairStillFailsToCompile(): void
    {
        $java = LanguageProfileRegistry::forSlug('java', 'Java');

        $judge = $this->createStub(JudgeClientInterface::class);
        $judge->method('runMany')->willReturnOnConsecutiveCalls(
            [
                ['status_id' => 6, 'compile_output' => 'error: first'],
                ['status_id' => 6, 'compile_output' => 'error: first'],
            ],
            [
                ['status_id' => 6, 'compile_output' => 'error: still broken'],
                ['status_id' => 6, 'compile_output' => 'error: still broken'],
            ]
        );

        $ai = $this->createMock(AiClientInterface::class);
        $ai->method('isConfigured')->willReturn(true);
        $ai->method('model')->willReturn('gemini-test');
        $ai->expects($this->once())
            ->method('generate')
            ->willReturn([
                'text' => json_encode([
                    'reply'   => 'Tried fixing syntax.',
                    'changes' => [
                        'exercise' => [
                            'reference_solution' => 'public class Main { broken v2 }',
                        ],
                    ],
                ]),
                'input_tokens'  => 100,
                'output_tokens' => 60,
            ]);

        $verifier = new ComposerVerifier($judge, $ai);
        $brokenRef = 'public class Main { broken v1 }';
        $draft = [
            'lesson'   => null,
            'quiz'     => null,
            'exercise' => [
                'title'              => 'Broken',
                'instructions_md'    => 'Read n and print n.',
                'starter_code'       => 'public class Main {}',
                'reference_solution' => $brokenRef,
                'difficulty'         => 'easy',
                'xp_reward'          => 25,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 262144,
            ],
            'test_cases' => [
                ['stdin' => "3\n", 'expected_stdout' => null, 'category' => 'typical', 'verified' => false],
                ['stdin' => "0\n", 'expected_stdout' => null, 'category' => 'boundary', 'verified' => false],
            ],
        ];

        $res = $verifier->verify($draft, $java, 62, 'beginner', true);

        $this->assertFalse($res['verification']['passed']);
        $this->assertTrue($res['verification']['repair_attempted']);
        $this->assertFalse($res['verification']['auto_repaired']);
        $this->assertSame('error: first', $res['verification']['compile_output']);
        $this->assertSame($brokenRef, $res['draft']['exercise']['reference_solution']);
        $this->assertCount(2, $res['draft']['test_cases']);
        $this->assertFalse($res['draft']['test_cases'][0]['verified']);
        $this->assertFalse($res['ai_logs'][0]['response']['repaired']);
    }

    public function testThrowsValidationErrorWhenMissingReferenceOrTests(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');
        $verifier = new ComposerVerifier($this->createStub(JudgeClientInterface::class));

        try {
            $verifier->verify(['exercise' => null, 'test_cases' => []], $java, 62, 'beginner');
            $this->fail('Expected missing_reference ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('missing_reference', $e->errorCode);
        }

        try {
            $verifier->verify([
                'exercise'   => ['reference_solution' => 'public class Main {}'],
                'test_cases' => [],
            ], $java, 62, 'beginner');
            $this->fail('Expected missing_tests ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('missing_tests', $e->errorCode);
        }
    }
}