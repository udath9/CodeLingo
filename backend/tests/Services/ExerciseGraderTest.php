<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\ExerciseGrader;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use PHPUnit\Framework\TestCase;

final class ExerciseGraderTest extends TestCase
{
    /** @return array<string,mixed> */
    private function test(int $id, string $expected, bool $hidden = false, string $mode = 'trim'): array
    {
        return [
            'id'              => $id,
            'stdin'           => 'in',
            'expected_stdout' => $expected,
            'is_hidden'       => $hidden,
            'compare_mode'    => $mode,
            'category'        => $hidden ? 'edge' : null,
        ];
    }

    /** @return array<string,mixed> */
    private function judged(int $status, string $stdout = '', string $stderr = '', string $compile = ''): array
    {
        return [
            'status_id'      => $status,
            'stdout'         => $stdout,
            'stderr'         => $stderr,
            'compile_output' => $compile,
            'message'        => '',
            'time_ms'        => 12,
            'memory_kb'      => 2048,
        ];
    }

    public function testAllTestsPassingPassesTheExercise(): void
    {
        $graded = ExerciseGrader::grade(
            [$this->test(1, '30'), $this->test(2, '12', true)],
            [$this->judged(3, "30\n"), $this->judged(3, '12')]
        );

        $this->assertTrue($graded['passed']);
        $this->assertSame(2, $graded['tests_passed']);
        $this->assertSame(2, $graded['tests_total']);
        $this->assertSame(['passed', 'passed'], array_column($graded['results'], 'status'));
        $this->assertSame([false, true], array_column($graded['results'], 'hidden'));
    }

    public function testOneWrongAnswerFailsTheExercise(): void
    {
        $graded = ExerciseGrader::grade(
            [$this->test(1, '30'), $this->test(2, '12')],
            [$this->judged(3, '30'), $this->judged(3, '99')]
        );

        $this->assertFalse($graded['passed']);
        $this->assertSame(1, $graded['tests_passed']);
        $this->assertSame(['passed', 'wrong_answer'], array_column($graded['results'], 'status'));
    }

    public function testCompileErrorsAreReportedOnceWithTheirMessage(): void
    {
        $message = "Main.java:1: error: ';' expected";
        $graded = ExerciseGrader::grade(
            [$this->test(1, 'a'), $this->test(2, 'b')],
            [$this->judged(6, '', '', $message), $this->judged(6, '', '', $message)]
        );

        $this->assertFalse($graded['passed']);
        $this->assertSame($message, $graded['compile_output']);
        $this->assertSame(['compile_error', 'compile_error'], array_column($graded['results'], 'status'));
        $this->assertSame($message, $graded['results'][0]['stderr']);
    }

    public function testTimeoutsAndRuntimeErrorsAreTold(): void
    {
        $graded = ExerciseGrader::grade(
            [$this->test(1, 'a'), $this->test(2, 'b')],
            [$this->judged(5), $this->judged(11, '', 'Exception in thread "main"')]
        );

        $this->assertSame(['timeout', 'runtime_error'], array_column($graded['results'], 'status'));
        $this->assertSame('Exception in thread "main"', $graded['results'][1]['stderr']);
    }

    public function testAnInternalCheckerErrorIsNeverTheLearnersFault(): void
    {
        $this->expectException(JudgeUnavailableException::class);

        ExerciseGrader::grade([$this->test(1, 'a')], [$this->judged(13)]);
    }

    public function testTheWrongNumberOfResultsIsACheckerProblem(): void
    {
        $this->expectException(JudgeUnavailableException::class);

        ExerciseGrader::grade([$this->test(1, 'a'), $this->test(2, 'b')], [$this->judged(3, 'a')]);
    }

    public function testStoredOutputIsTruncatedButTheComparisonUsesTheFullOutput(): void
    {
        $big = str_repeat('a', 5000);
        $graded = ExerciseGrader::grade([$this->test(1, $big)], [$this->judged(3, $big)]);

        $this->assertTrue($graded['passed']);
        $this->assertSame(2048, strlen($graded['results'][0]['actual_stdout']));
    }

    public function testInvalidUtf8OutputIsMadeSafe(): void
    {
        $graded = ExerciseGrader::grade([$this->test(1, 'ok')], [$this->judged(3, "ok\xFF\xFE")]);

        $this->assertTrue(mb_check_encoding($graded['results'][0]['actual_stdout'], 'UTF-8'));
        $this->assertNotFalse(json_encode($graded['results'][0]));
    }

    public function testNoTestsNeverPasses(): void
    {
        $graded = ExerciseGrader::grade([], []);

        $this->assertFalse($graded['passed']);
    }
}