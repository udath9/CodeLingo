<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\AiInteractionRepository;
use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\InstructorExerciseRepository;
use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\AiFactory;
use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\TestGenPrompt;
use CodeLingo\Services\Ai\TestGenValidator;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Services\Judge\JudgeFactory;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\ExerciseFormValidator;
use CodeLingo\Support\Validator;
use InvalidArgumentException;

/**
 * Generates draft test cases for an instructor's coding exercise:
 * 1. Ask the AI for diverse stdin inputs only (never expected outputs).
 * 2. Run the saved reference solution in Judge0 against each input to compute expected_stdout.
 * 3. Discard any input on which the reference solution errors or times out.
 * 4. Store surviving cases as source='ai_suggested', status='draft' for manual approval.
 */
final class InstructorAiTestService
{
    private const DEFAULT_COUNT = 8;
    private const MAX_COUNT = 15;
    private const DEFAULT_DAILY_LIMIT = 20; // spec section 7.9

    public function __construct(
        private InstructorExerciseRepository $exercises = new InstructorExerciseRepository(),
        private AiInteractionRepository $interactions = new AiInteractionRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository(),
        private ?AiClientInterface $ai = null,
        private ?JudgeClientInterface $judge = null
    ) {
    }

    public function generateTests(int $exerciseId, array $actor, array $input = []): array
    {
        $exercise = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }

        $actorId = (int) $actor['id'];
        if ($actor['role'] !== 'admin' && $actorId !== (int) $exercise['created_by']) {
            throw new ApiException('forbidden', 'You can only generate tests for exercises that you created.', 403);
        }

        $v = new Validator($input);
        $count = array_key_exists('count', $input) && $input['count'] !== '' && $input['count'] !== null
            ? $v->intRange('count', 1, self::MAX_COUNT, 'Number of tests')
            : self::DEFAULT_COUNT;
        $ioNotes = $v->optionalText('io_notes', 1000, 'Input/output format notes');
        $v->throwIfFailed();

        $reference = trim((string) ($exercise['reference_solution'] ?? ''));
        if ($reference === '') {
            throw new ApiException(
                'missing_reference',
                'Save a working reference solution before generating test cases with AI.',
                422,
                ['reference_solution' => 'Reference solution is required.']
            );
        }

        $this->enforceQuotas($actorId);

        $ai = $this->ai ??= AiFactory::make();
        if (!$ai->isConfigured()) {
            throw new ApiException(
                'ai_unavailable',
                'AI test generation is not configured on this server. You can still add manual tests.',
                503
            );
        }

        $existingTests = $this->exercises->listTests($exerciseId);
        $existingStdins = array_map(static fn (array $t): string => (string) $t['stdin'], $existingTests);

        $systemPrompt = TestGenPrompt::systemPrompt();
        $userMessage = TestGenPrompt::userMessage(
            (string) $exercise['title'],
            (string) $exercise['instructions_md'],
            $reference,
            (int) $count,
            $ioNotes,
            $existingStdins
        );

        // Spec 7.8: retry once on invalid JSON output before failing cleanly.
        $parsed = $this->callAiWithSingleRetry($ai, $actorId, $exerciseId, $systemPrompt, $userMessage, $existingStdins, (int) $count);
        $proposed = $parsed['cases'];

        if ($proposed === []) {
            $formatted = array_map([self::class, 'formatTest'], $existingTests);
            return [
                'created_count'      => 0,
                'created_tests'      => [],
                'discarded'          => [],
                'skipped_duplicates' => $parsed['skipped_duplicates'],
                'skipped_invalid'    => $parsed['skipped_invalid'],
                'compile_output'     => null,
                'model'              => $parsed['model'],
                'tests'              => $formatted,
                'checklist'          => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $formatted),
            ];
        }

        // Run the saved reference solution in Judge0 to compute real expected outputs.
        $timeLimitMs = max(500, (int) $exercise['time_limit_ms']);
        $limits = [
            'cpu_time_limit'  => round($timeLimitMs / 1000, 2),
            'wall_time_limit' => round(min(20000, max(5000, $timeLimitMs * 2)) / 1000, 2),
            'memory_limit'    => (int) $exercise['memory_limit_kb'],
        ];
        $stdins = array_map(static fn (array $c): string => $c['stdin'], $proposed);

        $judge = $this->judge ??= JudgeFactory::make();
        try {
            $judged = $judge->runMany(
                $reference,
                (int) $exercise['judge0_language_id'],
                $stdins,
                $limits
            );
        } catch (JudgeUnavailableException $e) {
            throw new ApiException(
                'judge_unavailable',
                'The code runner is not available right now, so expected outputs could not be verified: ' . $e->getMessage(),
                503
            );
        }

        if (count($judged) !== count($proposed)) {
            throw new ApiException(
                'judge_unavailable',
                'The code runner returned an unexpected number of results.',
                503
            );
        }

        $nextOrder = $this->exercises->nextTestOrderNo($exerciseId);
        $createdTests = [];
        $discarded = [];
        $compileOutput = null;

        foreach ($proposed as $index => $case) {
            $result = $judged[$index];
            $statusId = (int) ($result['status_id'] ?? 0);

            if ($statusId !== 3) {
                $reason = self::judgeFailureLabel($statusId);
                if ($statusId === 6 && $compileOutput === null) {
                    $compileOutput = ExerciseGrader::clean((string) ($result['compile_output'] ?? ''));
                }
                $discarded[] = [
                    'stdin'     => $case['stdin'],
                    'category'  => $case['category'],
                    'ai_reason' => $case['reason'],
                    'reason'    => $reason,
                ];
                continue;
            }

            $stdout = ExerciseGrader::clean((string) ($result['stdout'] ?? ''));
            $stdout = rtrim(str_replace(["\r\n", "\r"], "\n", $stdout), "\n");

            $testPayload = [
                'stdin'           => $case['stdin'],
                'expected_stdout' => $stdout,
                // Typical cases start visible; boundary/edge/tricky cases start hidden.
                'is_hidden'       => $case['category'] !== 'typical',
                'weight'          => 1,
                'compare_mode'    => 'trim',
                'category'        => $case['category'],
                'status'          => 'draft',
            ];

            $newId = $this->exercises->createTest($exerciseId, $testPayload, $nextOrder, 'ai_suggested');
            $createdTests[] = [
                'id'              => $newId,
                'order_no'        => $nextOrder,
                'stdin'           => $case['stdin'],
                'expected_stdout' => $stdout,
                'is_hidden'       => $testPayload['is_hidden'],
                'category'        => $case['category'],
                'reason'          => $case['reason'],
                'status'          => 'draft',
                'source'          => 'ai_suggested',
            ];
            $nextOrder++;
        }

        if ($createdTests !== []) {
            $this->activity->log(
                $actorId,
                'created',
                'test_case',
                $exerciseId,
                (string) $exercise['title'],
                'AI generated ' . count($createdTests) . ' draft test case(s)'
            );
        }

        $allTests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));

        return [
            'created_count'      => count($createdTests),
            'created_tests'      => $createdTests,
            'discarded'          => $discarded,
            'skipped_duplicates' => $parsed['skipped_duplicates'],
            'skipped_invalid'    => $parsed['skipped_invalid'],
            'compile_output'     => $compileOutput,
            'model'              => $parsed['model'],
            'tests'              => $allTests,
            'checklist'          => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $allTests),
        ];
    }

    /**
     * @param list<string> $existingStdins
     * @return array{
     *     cases: list<array{stdin: string, category: string, reason: string}>,
     *     skipped_duplicates: int,
     *     skipped_invalid: int,
     *     model: string
     * }
     */
    private function callAiWithSingleRetry(
        AiClientInterface $ai,
        int $actorId,
        int $exerciseId,
        string $systemPrompt,
        string $userMessage,
        array $existingStdins,
        int $count
    ): array {
        $lastError = 'Invalid AI response.';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $ai->generate($systemPrompt, $userMessage, [
                    'thinking'          => 'low',
                    'max_output_tokens' => 2048,
                ]);
            } catch (AiUnavailableException $e) {
                error_log('AI testgen failed (' . $ai->model() . '): ' . $e->getMessage());
                $this->interactions->log(
                    $actorId,
                    null,
                    $exerciseId,
                    'testgen',
                    $ai->model(),
                    TestGenPrompt::VERSION,
                    0,
                    0,
                    'error',
                    ['error' => mb_substr($e->getMessage(), 0, 250)]
                );
                throw new ApiException(
                    'ai_unavailable',
                    'AI test generation is busy right now. Please try again in a minute.',
                    503
                );
            }

            $inputTokens = (int) ($response['input_tokens'] ?? 0);
            $outputTokens = (int) ($response['output_tokens'] ?? 0);

            try {
                $parsed = TestGenValidator::parse((string) $response['text'], $existingStdins, $count);

                $this->interactions->log(
                    $actorId,
                    null,
                    $exerciseId,
                    'testgen',
                    $ai->model(),
                    TestGenPrompt::VERSION,
                    $inputTokens,
                    $outputTokens,
                    'ok',
                    [
                        'requested'          => $count,
                        'proposed'           => count($parsed['cases']),
                        'skipped_duplicates' => $parsed['skipped_duplicates'],
                        'skipped_invalid'    => $parsed['skipped_invalid'],
                    ]
                );

                return array_merge($parsed, ['model' => $ai->model()]);
            } catch (InvalidArgumentException $e) {
                $lastError = $e->getMessage();
                $this->interactions->log(
                    $actorId,
                    null,
                    $exerciseId,
                    'testgen',
                    $ai->model(),
                    TestGenPrompt::VERSION,
                    $inputTokens,
                    $outputTokens,
                    'invalid',
                    ['error' => $lastError, 'attempt' => $attempt]
                );
            }
        }

        throw new ApiException(
            'ai_invalid_output',
            'The AI returned an unexpected format (' . $lastError . '). Please try again.',
            502
        );
    }

    private function enforceQuotas(int $actorId): void
    {
        $monthlyCap = (int) (Config::get('AI_MONTHLY_CALL_CAP') ?: 0);
        if ($monthlyCap > 0) {
            $monthStart = gmdate('Y-m-01 00:00:00');
            if ($this->interactions->countAllCallsSince($monthStart) >= $monthlyCap) {
                throw new ApiException(
                    'ai_cap_reached',
                    'The monthly AI call cap has been reached. You can still add and run manual tests.',
                    429
                );
            }
        }

        $dailyLimit = (int) (Config::get('AI_TESTGEN_DAILY_LIMIT') ?: self::DEFAULT_DAILY_LIMIT);
        if ($dailyLimit > 0) {
            $since = gmdate('Y-m-d H:i:s', time() - 86400);
            if ($this->interactions->countKindCallsSince($actorId, 'testgen', $since) >= $dailyLimit) {
                throw new ApiException(
                    'too_many_requests',
                    "You have reached your daily limit of {$dailyLimit} AI test-generation calls.",
                    429
                );
            }
        }
    }

    private static function judgeFailureLabel(int $statusId): string
    {
        if ($statusId === 5) {
            return 'timeout';
        }
        if ($statusId === 6) {
            return 'compile_error';
        }
        if ($statusId >= 7 && $statusId <= 12) {
            return 'runtime_error';
        }

        return 'sandbox_error';
    }

    private static function formatTest(array $row): array
    {
        return [
            'id'              => (int) $row['id'],
            'exercise_id'     => (int) $row['exercise_id'],
            'stdin'           => (string) $row['stdin'],
            'expected_stdout' => (string) $row['expected_stdout'],
            'is_hidden'       => (int) $row['is_hidden'] === 1,
            'weight'          => (int) $row['weight'],
            'compare_mode'    => $row['compare_mode'],
            'source'          => $row['source'],
            'status'          => $row['status'],
            'category'        => $row['category'],
            'order_no'        => (int) $row['order_no'],
        ];
    }
}