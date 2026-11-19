<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Middleware\RateLimiter;
use CodeLingo\Repositories\AiInteractionRepository;
use CodeLingo\Repositories\ExerciseRepository;
use CodeLingo\Repositories\GamificationRepository;
use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\AiFactory;
use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\HintPrompt;
use CodeLingo\Services\Ai\HintValidator;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\GameConfig;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * AI hints for failed submissions (spec section 7.6B and 7.9).
 * The AI only ever produces text to display. It can never change a test result, XP or progress.
 */
final class HintService
{
    private const DEFAULT_MONTHLY_CAP = 2000;

    private const FALLBACK = [
        1 => 'Compare the "Expected" and "Your output" columns for the failing example, line by line. Find the first place they differ. What does your code do at that point?',
        2 => 'Check how your program reads its input and what exactly it prints: capital letters, spaces and punctuation all count. Re-read the lesson section about this topic.',
        3 => 'Write the steps in plain words first: read the input, do the calculation or decision, print the result. Then check each step of your code against your list.',
    ];

    private AiClientInterface $client;

    public function __construct(
        private ExerciseRepository $exercises = new ExerciseRepository(),
        private AiInteractionRepository $ai = new AiInteractionRepository(),
        private LearningService $learning = new LearningService(),
        private GamificationRepository $users = new GamificationRepository(),
        private RateLimiter $limiter = new RateLimiter(),
        ?AiClientInterface $client = null
    ) {
        $this->client = $client ?? AiFactory::make();
    }

    /** Same exercise, level, code (ignoring spaces and indentation) and failing tests means the same hint. */
    public static function cacheKey(int $exerciseId, int $level, string $code, array $failingTestIds): string
    {
        $normalised = trim((string) preg_replace('/\s+/', ' ', $code));
        sort($failingTestIds);

        return hash('sha256', implode('|', [$exerciseId, $level, $normalised, implode(',', $failingTestIds)]));
    }

    /** Gives a hint for a failed attempt. Returns the hint plus the learner's hint count and the XP at stake. */
    public function hint(int $attemptId, int $userId, array $input, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $level = $input['level'] ?? null;
        if (!is_int($level) || $level < 1 || $level > 3) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['level' => 'Level must be 1, 2 or 3.']);
        }

        if (!$this->client->isConfigured()) {
            throw new ApiException('ai_disabled', 'AI hints are not available right now.', 503);
        }

        $attempt = $this->exercises->findAttempt($attemptId);
        if ($attempt === null || (int) $attempt['user_id'] !== $userId) {
            throw new ApiException('not_found', 'Attempt not found.', 404);
        }
        if ($attempt['status'] !== 'failed') {
            throw new ApiException('hint_not_needed', 'Hints are for submissions that did not pass.', 409);
        }

        $exerciseId = (int) $attempt['exercise_id'];
        $exercise = $this->requireExercise($exerciseId);
        $this->learning->lessonContext((int) $exercise['lesson_id'], $userId);

        $rows = $this->exercises->attemptResults($attemptId);
        $code = (string) $this->exercises->attemptCode($attemptId);
        $failing = [];
        $compileError = null;
        foreach ($rows as $row) {
            if ($row['status'] !== 'passed') {
                $failing[] = $row['test_id'];
            }
            if ($compileError === null && $row['status'] === 'compile_error') {
                $compileError = $row['stderr'];
            }
        }

        $key = self::cacheKey($exerciseId, $level, $code, $failing);
        $dayStart = $this->dayStartUtc($now, $userId);
        $cacheSince = $now->modify('-' . (int) GameConfig::get('ai_cache_hours') . ' hours')->format('Y-m-d H:i:s');

        // 1. The learner already has exactly this hint: show it again, for free.
        $own = $this->ai->findOwnHint($userId, $key, $cacheSince);
        if ($own !== null) {
            return $this->response($own, 'cache', $exercise, $userId, $dayStart);
        }

        // 2. Limits.
        $cooldown = (int) GameConfig::get('hint_cooldown_seconds');
        if ($this->limiter->tooMany('hint:' . $userId, 1, $cooldown)) {
            throw new ApiException('too_many_requests', 'Please wait a few seconds before asking for another hint.', 429);
        }
        $perExercise = (int) GameConfig::get('hints_per_exercise_per_day');
        if ($this->ai->countHintsSince($userId, $exerciseId, $dayStart) >= $perExercise) {
            throw new ApiException('hint_limit', "You have used all $perExercise hints for this exercise today. Try again tomorrow.", 429);
        }

        // 3. Someone already got this exact hint: reuse it (it still counts as a hint for this learner).
        $shared = $this->ai->findAnyHint($key, $cacheSince);
        if ($shared !== null) {
            $this->limiter->hit('hint:' . $userId);
            $this->ai->log($userId, $attemptId, $exerciseId, 'hint', $this->client->model(), HintPrompt::VERSION, 0, 0, 'cached', $shared);

            return $this->response($shared, 'cache', $exercise, $userId, $dayStart);
        }

        // 4. A real AI call: check the daily and monthly budgets first.
        if ($this->ai->countCallsSince($userId, $dayStart) >= (int) GameConfig::get('ai_calls_per_user_per_day')) {
            throw new ApiException('hint_limit', 'You have reached the daily AI limit. Try again tomorrow.', 429);
        }
        $monthCap = (int) (Config::get('AI_MONTHLY_CALL_CAP') ?: self::DEFAULT_MONTHLY_CAP);
        if ($this->ai->countAllCallsSince($now->format('Y-m-01 00:00:00')) >= $monthCap) {
            throw new ApiException('ai_disabled', 'AI hints are switched off for the rest of this month. Grading still works as normal.', 503);
        }

        $this->limiter->hit('hint:' . $userId);

        $system = HintPrompt::system();
        $user = HintPrompt::user((string) $exercise['instructions_md'], $code, HintPrompt::describeResults($rows, $compileError), $level);

        $parsed = null;
        $inputTokens = 0;
        $outputTokens = 0;

        // Ask, and if the answer is not usable ask once more (spec 7.8).
        for ($try = 1; $try <= 2 && $parsed === null; $try++) {
            try {
                $out = $this->client->generate($system, $user, ['thinking' => self::thinkingLevel(), 'max_output_tokens' => 2048]);
            } catch (AiUnavailableException $e) {
                error_log('AI hint failed: ' . $e->getMessage());
                $this->ai->log($userId, $attemptId, $exerciseId, 'hint', $this->client->model(), HintPrompt::VERSION, $inputTokens, $outputTokens, 'error', null);
                throw new ApiException('ai_busy', 'Hints are busy right now. Please try again in a minute.', 503);
            }

            $inputTokens += $out['input_tokens'];
            $outputTokens += $out['output_tokens'];
            $parsed = HintValidator::parse($out['text']);
        }

        if ($parsed === null) {
            // The AI answered twice with something we cannot use: give a general tip. Free, and not counted as a hint.
            $this->ai->log($userId, $attemptId, $exerciseId, 'hint', $this->client->model(), HintPrompt::VERSION, $inputTokens, $outputTokens, 'invalid', null);

            return $this->response([
                'level'             => $level,
                'hint'              => self::FALLBACK[$level] . ' (The AI helper could not write a hint this time, so this is a general tip. It did not cost any XP.)',
                'concept_to_review' => '',
                'mistake_category'  => 'other',
            ], 'fallback', $exercise, $userId, $dayStart);
        }

        $payload = ['cache_key' => $key, 'level' => $level] + $parsed;
        $this->ai->log($userId, $attemptId, $exerciseId, 'hint', $this->client->model(), HintPrompt::VERSION, $inputTokens, $outputTokens, 'ok', $payload);

        return $this->response($payload, 'ai', $exercise, $userId, $dayStart);
    }

    /** The hints the learner has already been given for an exercise (so a page refresh does not lose them). */
    public function listForExercise(int $exerciseId, int $userId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $exercise = $this->requireExercise($exerciseId);
        $this->learning->lessonContext((int) $exercise['lesson_id'], $userId);

        $byLevel = [];
        foreach ($this->ai->hintsFor($userId, $exerciseId) as $payload) {
            $byLevel[(int) ($payload['level'] ?? 1)] = $this->publicHint($payload, 'cache'); // the newest hint of each level wins
        }
        ksort($byLevel);

        return ['hints' => array_values($byLevel)] + $this->counters($exercise, $userId, $this->dayStartUtc($now, $userId));
    }

    /** From AI_THINKING in .env: low, medium or high. Anything else ("off") sends no thinking setting at all. */
    private static function thinkingLevel(): string
    {
        $level = strtolower(trim((string) Config::get('AI_THINKING', 'low')));

        return in_array($level, ['low', 'medium', 'high'], true) ? $level : '';
    }

    /** @param array<string,mixed> $payload */
    private function response(array $payload, string $source, array $exercise, int $userId, string $dayStart): array
    {
        return ['hint' => $this->publicHint($payload, $source)] + $this->counters($exercise, $userId, $dayStart);
    }

    /** @param array<string,mixed> $payload */
    private function publicHint(array $payload, string $source): array
    {
        return [
            'level'             => (int) ($payload['level'] ?? 1),
            'text'              => (string) ($payload['hint'] ?? ''),
            'concept_to_review' => (string) ($payload['concept_to_review'] ?? ''),
            'mistake_category'  => (string) ($payload['mistake_category'] ?? 'other'),
            'source'            => $source,
        ];
    }

    /** @return array{hints_used: int, hints_left_today: int, xp_if_passed_now: int, cost_per_hint: int} */
    private function counters(array $exercise, int $userId, string $dayStart): array
    {
        $exerciseId = (int) $exercise['id'];
        $used = $this->exercises->hintsUsed($userId, $exerciseId);
        $left = max(0, (int) GameConfig::get('hints_per_exercise_per_day') - $this->ai->countHintsSince($userId, $exerciseId, $dayStart));

        // The same rule ExerciseService uses when it pays XP: reward minus 5 per hint, never below 5.
        $reward = (int) $exercise['xp_reward'];
        $penalty = (int) GameConfig::get('exercise_hint_penalty');
        $minimum = (int) GameConfig::get('exercise_min_xp');

        return [
            'hints_used'       => $used,
            'hints_left_today' => $left,
            'xp_if_passed_now' => min($reward, max($minimum, $reward - $penalty * $used)),
            'cost_per_hint'    => $penalty,
        ];
    }

    /** Midnight at the start of the learner's own day, as a UTC time string. */
    private function dayStartUtc(DateTimeImmutable $now, int $userId): string
    {
        try {
            $zone = new DateTimeZone($this->users->userTimezone($userId));
        } catch (Exception) {
            $zone = new DateTimeZone('Asia/Colombo');
        }

        return $now->setTimezone($zone)->setTime(0, 0, 0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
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