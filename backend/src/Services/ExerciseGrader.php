<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Services\Judge\JudgeUnavailableException;

/** Turns the code checker's raw results into pass or fail per test. No database here. */
final class ExerciseGrader
{
    private const MAX_STORED_BYTES = 2048;

    /**
     * @param list<array<string,mixed>> $tests  id, stdin, expected_stdout, is_hidden, compare_mode, category
     * @param list<array<string,mixed>> $judged one result per test, in the same order (see JudgeClientInterface)
     * @return array{passed: bool, tests_passed: int, tests_total: int, compile_output: ?string, results: list<array<string,mixed>>}
     *
     * @throws JudgeUnavailableException when the checker itself failed (an internal error is never the learner's fault)
     */
    public static function grade(array $tests, array $judged): array
    {
        $tests = array_values($tests);
        $judged = array_values($judged);

        if (count($judged) !== count($tests)) {
            throw new JudgeUnavailableException('The code checker returned the wrong number of results.');
        }

        $results = [];
        $passedCount = 0;
        $compileOutput = null;

        foreach ($tests as $i => $test) {
            $judge = $judged[$i];
            $statusId = (int) $judge['status_id'];
            $stderr = (string) $judge['stderr'];

            if ($statusId === 3) { // ran to the end: now compare the output
                $status = OutputComparator::matches(
                    (string) $test['expected_stdout'],
                    (string) $judge['stdout'],
                    (string) $test['compare_mode']
                ) ? 'passed' : 'wrong_answer';
            } elseif ($statusId === 5) {
                $status = 'timeout';
            } elseif ($statusId === 6) {
                $status = 'compile_error';
                $stderr = (string) $judge['compile_output'];
                $compileOutput ??= self::clean($stderr);
            } elseif ($statusId >= 7 && $statusId <= 12) {
                $status = 'runtime_error';
            } else {
                throw new JudgeUnavailableException("The code checker reported an internal problem (status $statusId).");
            }

            if ($status === 'passed') {
                $passedCount++;
            }

            $results[] = [
                'test_id'         => (int) $test['id'],
                'hidden'          => (bool) $test['is_hidden'],
                'category'        => $test['category'] ?? null,
                'status'          => $status,
                'stdin'           => (string) $test['stdin'],
                'expected_stdout' => (string) $test['expected_stdout'],
                'actual_stdout'   => self::clean((string) $judge['stdout']),
                'stderr'          => self::clean($stderr),
                'time_ms'         => $judge['time_ms'],
                'memory_kb'       => $judge['memory_kb'],
            ];
        }

        return [
            'passed'         => $tests !== [] && $passedCount === count($tests),
            'tests_passed'   => $passedCount,
            'tests_total'    => count($tests),
            'compile_output' => $compileOutput,
            'results'        => $results,
        ];
    }

    /** Makes learner output safe to store and send: valid UTF-8, at most 2 KB. */
    public static function clean(string $text): string
    {
        return mb_strcut(mb_scrub($text, 'UTF-8'), 0, self::MAX_STORED_BYTES, 'UTF-8');
    }
}