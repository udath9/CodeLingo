<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Middleware\RateLimiter;
use CodeLingo\Repositories\ExerciseRepository;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Services\Judge\JudgeFactory;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\GameConfig;

/**
 * Business rules for coding exercises.
 * Hard rules: learner code only ever runs in the code checker; reference solutions and hidden tests
 * never leave this class; AI plays no part in pass or fail.
 */
final class ExerciseService
{
    private const MAX_CODE_BYTES = 10240;       // 10 KB
    private const SECONDS_BETWEEN_RUNS = 3;     // one run or submit every 3 seconds per learner
    private const RUNS_PER_HOUR = 300;
    private const SUBMITS_PER_HOUR = 120;

    private JudgeClientInterface $judge;

    public function __construct(
        private ExerciseRepository $exercises = new ExerciseRepository(),
        private LearningService $learning = new LearningService(),
        private RateLimiter $limiter = new RateLimiter(),
        ?JudgeClientInterface $judge = null
    ) {
        $this->judge = $judge ?? JudgeFactory::make();
    }

    /** What the learner may see: instructions, starter code, the example tests and how many are hidden. */
    public function show(int $exerciseId, int $userId): array
    {
        $exercise = $this->requireExercise($exerciseId);
        $this->learning->lessonContext((int) $exercise['lesson_id'], $userId);

        $visible = [];
        $hiddenCount = 0;
        foreach ($this->exercises->tests($exerciseId) as $test) {
            if ($test['is_hidden']) {
                $hiddenCount++;
                continue;
            }
            $visible[] = ['id' => $test['id'], 'stdin' => $test['stdin'], 'expected_stdout' => $test['expected_stdout']];
        }

        return [
            'exercise' => [
                'id'              => (int) $exercise['id'],
                'lesson_id'       => (int) $exercise['lesson_id'],
                'title'           => $exercise['title'],
                'instructions_md' => $exercise['instructions_md'],
                'starter_code'    => (string) $exercise['starter_code'],
                'difficulty'      => $exercise['difficulty'],
                'xp_reward'       => (int) $exercise['xp_reward'],
                'time_limit_ms'   => (int) $exercise['time_limit_ms'],
            ],
            'lesson'        => ['id' => (int) $exercise['lesson_id'], 'title' => $exercise['lesson_title']],
            'visible_tests' => $visible,
            'hidden_count'  => $hiddenCount,
            'my'            => [
                'passed'    => $this->exercises->hasPassed($userId, $exerciseId),
                'attempts'  => $this->exercises->attemptCount($userId, $exerciseId),
                'last_code' => $this->exercises->lastAttemptCode($userId, $exerciseId),
            ],
        ];
    }

    /** "Run": only the example tests. Nothing is saved and no XP is paid. */
    public function run(int $exerciseId, int $userId, array $input): array
    {
        $exercise = $this->requireExercise($exerciseId);
        $this->learning->lessonContext((int) $exercise['lesson_id'], $userId);
        $code = $this->validateCode($input);
        $this->throttle('exrun', $userId, self::RUNS_PER_HOUR);

        $tests = array_values(array_filter($this->exercises->tests($exerciseId), static fn (array $t): bool => !$t['is_hidden']));
        if ($tests === []) {
            throw new ApiException('no_tests', 'This exercise has no example tests to run.', 409);
        }

        $graded = $this->judgeAndGrade($exercise, $code, $tests);
        $this->cooldown('exrun', $userId);

        return [
            'mode'           => 'run',
            'passed'         => $graded['passed'],
            'tests_passed'   => $graded['tests_passed'],
            'tests_total'    => $graded['tests_total'],
            'compile_error'  => $graded['compile_output'],
            'results'        => $this->present($graded['results']),
        ];
    }

    /** "Submit": all approved tests. Saved as an attempt; the first pass pays XP and may complete the lesson. */
    public function submit(int $exerciseId, int $userId, array $input): array
    {
        $exercise = $this->requireExercise($exerciseId);
        $lessonId = (int) $exercise['lesson_id'];
        $context = $this->learning->lessonContext($lessonId, $userId);
        $code = $this->validateCode($input);
        $this->throttle('exsubmit', $userId, self::SUBMITS_PER_HOUR);

        $tests = $this->exercises->tests($exerciseId);
        if ($tests === []) {
            throw new ApiException('no_tests', 'This exercise has no tests yet.', 409);
        }

        // If the checker is down this throws, and nothing is saved: a broken checker never counts against the learner.
        $graded = $this->judgeAndGrade($exercise, $code, $tests);
        $this->cooldown('exsubmit', $userId);

        $alreadyPassed = $this->exercises->hasPassed($userId, $exerciseId);
        $hintsUsed = $this->exercises->hintsUsed($userId, $exerciseId);
        $xp = $graded['passed'] ? $this->xpFor($exercise, $hintsUsed) : 0;

        $attemptId = $this->exercises->saveAttempt(
            $userId,
            $exerciseId,
            $code,
            $graded,
            $hintsUsed,
            $graded['passed'] && !$alreadyPassed ? $xp : 0
        );

        $rewards = null;
        $lesson = [
            'id'             => $lessonId,
            'completed'      => $context['entry']['status'] === 'completed',
            'next_lesson_id' => $context['next_lesson_id'],
        ];

        if ($graded['passed']) {
            // The XP ledger ignores a second award for the same exercise, so passing again pays nothing.
            $done = $this->learning->completeIfRequirementsMet($lessonId, $userId, [
                GamificationService::exerciseEvent($exerciseId, $xp),
            ]);
            $rewards = $done['rewards'];
            $lesson['completed'] = $done['completed'];
            $lesson['next_lesson_id'] = $done['next_lesson_id'];
        }

        return [
            'attempt' => [
                'id'           => $attemptId,
                'status'       => $graded['passed'] ? 'passed' : 'failed',
                'tests_passed' => $graded['tests_passed'],
                'tests_total'  => $graded['tests_total'],
            ],
            'compile_error' => $graded['compile_output'],
            'results'       => $this->present($graded['results']),
            'rewards'       => $rewards,
            'lesson'        => $lesson,
        ];
    }

    /** Re-reads a saved attempt. Only its owner may see it. */
    public function attempt(int $attemptId, int $userId): array
    {
        $attempt = $this->exercises->findAttempt($attemptId);
        if ($attempt === null || (int) $attempt['user_id'] !== $userId) {
            throw new ApiException('not_found', 'Attempt not found.', 404);
        }

        $rows = $this->exercises->attemptResults($attemptId);

        $compileError = null;
        foreach ($rows as $row) {
            if ($row['status'] === 'compile_error') {
                $compileError = $row['stderr'];
                break;
            }
        }

        return [
            'attempt' => [
                'id'           => (int) $attempt['id'],
                'exercise_id'  => (int) $attempt['exercise_id'],
                'status'       => $attempt['status'],
                'tests_passed' => (int) $attempt['tests_passed'],
                'tests_total'  => (int) $attempt['tests_total'],
                'xp_awarded'   => (int) $attempt['xp_awarded'],
                'submitted_at' => (new \DateTimeImmutable((string) $attempt['submitted_at'], new \DateTimeZone('UTC')))->format('c'),
            ],
            'compile_error' => $compileError,
            'results'       => $this->present($rows),
        ];
    }

    /**
     * The limits sent to the code checker for an exercise.
     *
     * @return array{cpu_time_limit: float, wall_time_limit: float, memory_limit: int}
     */
    public static function limitsFor(array $exercise): array
    {
        $cpu = min(15.0, max(0.5, ((int) $exercise['time_limit_ms']) / 1000));

        return [
            'cpu_time_limit'  => $cpu,
            'wall_time_limit' => min(20.0, $cpu * 2),
            'memory_limit'    => min(512000, (int) $exercise['memory_limit_kb']),
        ];
    }

    /** Programs read their input line by line, so every input ends with a line break. */
    public static function stdinFor(string $stdin): string
    {
        return $stdin === '' || str_ends_with($stdin, "\n") ? $stdin : $stdin . "\n";
    }

    private function judgeAndGrade(array $exercise, string $code, array $tests): array
    {
        $stdins = array_map(static fn (array $test): string => self::stdinFor($test['stdin']), $tests);

        try {
            $judged = $this->judge->runMany($code, (int) $exercise['judge0_language_id'], $stdins, self::limitsFor($exercise));

            return ExerciseGrader::grade($tests, $judged);
        } catch (JudgeUnavailableException $e) {
            error_log('Code checker problem: ' . $e->getMessage());
            throw new ApiException('judge_unavailable', 'The code checker is not available right now. Please try again in a minute.', 503);
        }
    }

    /** XP for a first pass: the exercise's reward, minus 5 per AI hint used, but never below 5. */
    private function xpFor(array $exercise, int $hintsUsed): int
    {
        $reward = (int) $exercise['xp_reward'];
        $penalty = (int) GameConfig::get('exercise_hint_penalty');
        $minimum = (int) GameConfig::get('exercise_min_xp');

        return min($reward, max($minimum, $reward - $penalty * $hintsUsed));
    }

    /**
     * What a learner is allowed to see of each test result.
     * Hidden tests show only pass or fail and a label, never their input or output.
     *
     * @param list<array<string,mixed>> $results
     * @return list<array<string,mixed>>
     */
    private function present(array $results): array
    {
        $out = [];

        foreach ($results as $row) {
            if ($row['hidden']) {
                $out[] = ['hidden' => true, 'passed' => $row['status'] === 'passed', 'category' => $row['category']];
                continue;
            }

            $out[] = [
                'hidden'          => false,
                'test_id'         => $row['test_id'],
                'status'          => $row['status'],
                'passed'          => $row['status'] === 'passed',
                'stdin'           => $row['stdin'],
                'expected_stdout' => $row['expected_stdout'],
                'actual_stdout'   => $row['actual_stdout'],
                'stderr'          => $row['stderr'],
                'time_ms'         => $row['time_ms'],
            ];
        }

        return $out;
    }

    private function validateCode(array $input): string
    {
        $code = $input['code'] ?? null;

        if (!is_string($code) || trim($code) === '') {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['code' => 'Write some code first.']);
        }
        if (strlen($code) > self::MAX_CODE_BYTES) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['code' => 'Your code is longer than 10 KB.']);
        }

        return $code;
    }

    private function throttle(string $kind, int $userId, int $perHour): void
    {
        $short = $kind . ':' . $userId;
        $long = $kind . 'h:' . $userId;

        if ($this->limiter->tooMany($short, 1, self::SECONDS_BETWEEN_RUNS)) {
            throw new ApiException('too_many_requests', 'Please wait a few seconds before running your code again.', 429);
        }
        if ($this->limiter->tooMany($long, $perHour, 3600)) {
            throw new ApiException('too_many_requests', 'You have reached the hourly limit for running code. Please try again later.', 429);
        }

        $this->limiter->hit($short);
        $this->limiter->hit($long);
    }

        /** Restarts the pause when the checking is FINISHED, so the pause also covers slow gradings. */
    private function cooldown(string $kind, int $userId): void
    {
        $this->limiter->hit($kind . ':' . $userId);
    }

    private function requireExercise(int $exerciseId): array
    {
        $exercise = $this->exercises->findPublished($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Exercise not found.', 404);
        }

        return $exercise;
    }
}