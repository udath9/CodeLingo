<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\ComposerPatchValidator;
use CodeLingo\Support\LanguageProfileRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ComposerPatchValidatorTest extends TestCase
{
    public function testAppliesFullBundlePatchAndStripsAiExpectedStdout(): void
    {
        $python = LanguageProfileRegistry::forSlug('python');
        $fence = str_repeat('`', 3);

        $payload = json_encode([
            'reply'   => 'Created a Python bundle.',
            'changes' => [
                'lesson' => [
                    'title'      => 'For Loops in Python',
                    'content_md' => '## For loops\n\nUse `for` to iterate over ranges.',
                    'xp_reward'  => 15,
                ],
                'quiz' => [
                    'title'        => 'Loops Quiz',
                    'pass_percent' => 70,
                    'questions'    => [
                        [
                            'type'      => 'mcq_single',
                            'prompt_md' => 'What does range(3) yield?',
                            'options'   => [
                                ['text' => '0, 1, 2', 'is_correct' => true],
                                ['text' => '1, 2, 3', 'is_correct' => false],
                            ],
                        ],
                        [
                            'type'      => 'mcq_single',
                            'prompt_md' => 'Broken question with 2 right answers',
                            'options'   => [
                                ['text' => 'A', 'is_correct' => true],
                                ['text' => 'B', 'is_correct' => true],
                            ],
                        ],
                    ],
                ],
                'exercise' => [
                    'title'              => 'Sum 1 to N',
                    'instructions_md'    => 'Read integer n and print the sum from 1 to n.',
                    'reference_solution' => "n = int(input())\nprint(n * (n + 1) // 2)",
                    'difficulty'         => 'easy',
                ],
                'test_inputs' => [
                    ['stdin' => "5\n", 'category' => 'typical', 'reason' => 'Small n.', 'expected_stdout' => '999'],
                    ['stdin' => "0\n", 'category' => 'boundary', 'reason' => 'Zero n.'],
                ],
            ],
        ]);

        $raw = $fence . "json\n" . $payload . "\n" . $fence;
        $result = ComposerPatchValidator::applyPatch($raw, ComposerPatchValidator::emptyDraft(), $python);

        $this->assertSame('Created a Python bundle.', $result['reply']);
        $this->assertSame(['lesson', 'quiz', 'exercise', 'test_cases'], $result['updated_sections']);
        $this->assertSame(15, $result['draft']['lesson']['xp_reward']);
        $this->assertCount(1, $result['draft']['quiz']['questions']);
        $this->assertSame(1, $result['draft']['quiz']['questions'][0]['order_no']);
        $this->assertStringContainsString('def main()', $result['draft']['exercise']['starter_code']);
        $this->assertNull($result['draft']['test_cases'][0]['expected_stdout']);
        $this->assertFalse($result['draft']['test_cases'][0]['verified']);
        $this->assertFalse($result['draft']['test_cases'][0]['is_hidden']);
        $this->assertTrue($result['draft']['test_cases'][1]['is_hidden']);
        $this->assertTrue($result['invalidates_verification']);
        $this->assertNotEmpty($result['warnings']);
    }

    public function testPartialPatchPreservesUntouchedSectionsAndAppendsUniqueTests(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');
        $existing = [
            'lesson' => [
                'title'      => 'Loops',
                'content_md' => '## Loops\n\nRepeat steps cleanly.',
                'xp_reward'  => 10,
            ],
            'quiz' => [
                'title'        => 'Loops Quiz',
                'pass_percent' => 70,
                'questions'    => [],
            ],
            'exercise' => [
                'title'              => 'Double It',
                'instructions_md'    => 'Read n and print n * 2.',
                'starter_code'       => 'public class Main {}',
                'reference_solution' => 'public class Main {}',
                'difficulty'         => 'easy',
                'xp_reward'          => 25,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 262144,
            ],
            'test_cases' => [
                ['stdin' => "5\n", 'expected_stdout' => '10', 'is_hidden' => false, 'category' => 'typical', 'verified' => true],
            ],
        ];

        $lessonOnly = json_encode([
            'reply'   => 'Shortened the title.',
            'changes' => ['lesson' => ['title' => 'Java Loops']],
        ]);

        $r1 = ComposerPatchValidator::applyPatch((string) $lessonOnly, $existing, $java);
        $this->assertSame(['lesson'], $r1['updated_sections']);
        $this->assertSame('Java Loops', $r1['draft']['lesson']['title']);
        $this->assertSame('## Loops\n\nRepeat steps cleanly.', $r1['draft']['lesson']['content_md']);
        $this->assertFalse($r1['invalidates_verification']);
        $this->assertTrue($r1['draft']['test_cases'][0]['verified']);

        $appendPatch = json_encode([
            'reply'   => 'Added boundary test.',
            'changes' => [
                'add_test_inputs' => [
                    ['stdin' => "5\r\n", 'category' => 'typical', 'reason' => 'Duplicate.'],
                    ['stdin' => "0\n", 'category' => 'boundary', 'reason' => 'Zero case.'],
                ],
                'remove_sections' => ['quiz'],
            ],
        ]);

        $r2 = ComposerPatchValidator::applyPatch((string) $appendPatch, $r1['draft'], $java);
        $this->assertNull($r2['draft']['quiz']);
        $this->assertCount(2, $r2['draft']['test_cases']);
        $this->assertTrue($r2['invalidates_verification']);
        $this->assertNotEmpty($r2['warnings']);
    }

    public function testChangingReferenceSolutionInvalidatesVerification(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');
        $existing = [
            'lesson'     => null,
            'quiz'       => null,
            'exercise'   => [
                'title'              => 'Sum',
                'instructions_md'    => 'Read a and b and print a + b.',
                'starter_code'       => 'public class Main {}',
                'reference_solution' => 'public class Main { /* v1 */ }',
                'difficulty'         => 'easy',
                'xp_reward'          => 25,
                'time_limit_ms'      => 5000,
                'memory_limit_kb'    => 262144,
            ],
            'test_cases' => [
                ['stdin' => "1 2\n", 'expected_stdout' => '3', 'verified' => true],
            ],
        ];

        $patch = json_encode([
            'reply'   => 'Updated solution.',
            'changes' => ['exercise' => ['reference_solution' => 'public class Main { /* v2 */ }']],
        ]);

        $res = ComposerPatchValidator::applyPatch((string) $patch, $existing, $java);
        $this->assertTrue($res['invalidates_verification']);
        $this->assertFalse($res['draft']['test_cases'][0]['verified']);
    }

    public function testRejectsInvalidJsonAndTopLevelArrays(): void
    {
        $java = LanguageProfileRegistry::forSlug('java');

        try {
            ComposerPatchValidator::applyPatch('not json', ComposerPatchValidator::emptyDraft(), $java);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        ComposerPatchValidator::applyPatch('[{"reply":"wrong"}]', ComposerPatchValidator::emptyDraft(), $java);
    }
}