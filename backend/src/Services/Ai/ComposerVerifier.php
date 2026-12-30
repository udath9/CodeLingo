<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use CodeLingo\Services\ExerciseGrader;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\ApiException;
use InvalidArgumentException;

/**
 * Verifies a composer draft exercise against Judge0 using the course's judge0_language_id.
 * - Computes real expected_stdout values from passing runs (never trusts AI-guessed outputs).
 * - Discards runtime/timeout failing inputs and reports why.
 * - If compilation fails (status_id === 6), performs at most ONE bounded AI self-repair attempt
 *   and re-runs Judge0. Keeps original test inputs if compilation still fails.
 */
final class ComposerVerifier
{
    public function __construct(
        private JudgeClientInterface $judge,
        private ?AiClientInterface $ai = null
    ) {
    }

    /**
     * @param array<string,mixed> $draft
     * @param array<string,mixed> $languageProfile
     * @return array{
     *     draft: array<string,mixed>,
     *     verification: array<string,mixed>,
     *     ai_logs: list<array<string,mixed>>
     * }
     *
     * @throws ApiException              on missing exercise/reference/tests
     * @throws JudgeUnavailableException when Judge0 is unreachable or returns malformed results
     */
    public function verify(
        array $draft,
        array $languageProfile,
        int $judge0LanguageId,
        string $difficultyLevel,
        bool $allowAiRepair = true
    ): array {
        $exercise = isset($draft['exercise']) && is_array($draft['exercise']) ? $draft['exercise'] : null;
        $reference = trim((string) ($exercise['reference_solution'] ?? ''));
        if ($exercise === null || $reference === '') {
            throw new ApiException(
                'missing_reference',
                'Add an exercise with a reference solution before verifying in the sandbox.',
                422,
                ['reference_solution' => 'Reference solution is required.']
            );
        }

        $rawTests = isset($draft['test_cases']) && is_array($draft['test_cases'])
            ? array_values($draft['test_cases'])
            : [];
        if ($rawTests === []) {
            throw new ApiException(
                'missing_tests',
                'Add at least one test input before verifying in the sandbox.',
                422,
                ['test_cases' => 'At least one test input is required.']
            );
        }

        $timeLimitMs = max(500, (int) ($exercise['time_limit_ms'] ?? $languageProfile['default_time_limit_ms']));
        $memoryLimitKb = (int) ($exercise['memory_limit_kb'] ?? $languageProfile['default_memory_limit_kb']);
        $limits = [
            'cpu_time_limit'  => round($timeLimitMs / 1000, 2),
            'wall_time_limit' => round(min(20000, max(5000, $timeLimitMs * 2)) / 1000, 2),
            'memory_limit'    => $memoryLimitKb,
        ];
        $stdins = array_map(static fn (array $c): string => (string) ($c['stdin'] ?? ''), $rawTests);

        $judged = $this->runJudgeChecked($reference, $judge0LanguageId, $stdins, $limits);
        $compileOutput = self::extractCompileError($judged);

        $aiLogs = [];
        $repairAttempted = false;
        $autoRepaired = false;
        $repairSummary = null;

        if ($compileOutput !== null && $allowAiRepair && $this->ai !== null && $this->ai->isConfigured()) {
            $repairAttempted = true;
            $repair = $this->attemptCompileRepair(
                $draft,
                $exercise,
                $reference,
                $compileOutput,
                $languageProfile,
                $judge0LanguageId,
                $difficultyLevel,
                $stdins,
                $limits
            );

            $aiLogs = array_merge($aiLogs, $repair['ai_logs']);
            $repairSummary = $repair['summary'];

            if ($repair['repaired']) {
                $autoRepaired = true;
                $draft['exercise'] = $repair['exercise'];
                $judged = $repair['judged'];
                $compileOutput = null;
            }
        }

        $verifiedAt = gmdate('Y-m-d H:i:s');

        // Compilation still failed: preserve all test inputs (marked unverified) so nothing is lost.
        if ($compileOutput !== null) {
            $draft['test_cases'] = array_map(static function (array $case): array {
                $case['verified'] = false;
                return $case;
            }, $rawTests);

            return [
                'draft'        => $draft,
                'verification' => [
                    'passed'             => false,
                    'total_submitted'    => count($rawTests),
                    'verified_count'     => 0,
                    'discarded_count'    => 0,
                    'discarded'          => [],
                    'compile_output'     => $compileOutput,
                    'auto_repaired'      => false,
                    'repair_attempted'   => $repairAttempted,
                    'repair_summary'     => $repairSummary,
                    'judge0_language_id' => $judge0LanguageId,
                    'language_slug'      => (string) $languageProfile['slug'],
                    'verified_at'        => $verifiedAt,
                ],
                'ai_logs' => $aiLogs,
            ];
        }

        // Compiled cleanly: save Judge0 stdout for passing cases and discard runtime/timeout failures.
        $verifiedCases = [];
        $discarded = [];

        foreach ($rawTests as $index => $case) {
            $result = $judged[$index];
            $statusId = (int) ($result['status_id'] ?? 0);

            if ($statusId !== 3) {
                $stderr = ExerciseGrader::clean((string) ($result['stderr'] ?? ''));
                $discarded[] = [
                    'stdin'     => (string) ($case['stdin'] ?? ''),
                    'category'  => $case['category'] ?? 'typical',
                    'ai_reason' => (string) ($case['reason'] ?? ''),
                    'reason'    => self::failureLabel($statusId),
                    'stderr'    => $stderr === '' ? null : mb_substr($stderr, 0, 500),
                ];
                continue;
            }

            $stdout = ExerciseGrader::clean((string) ($result['stdout'] ?? ''));
            $stdout = rtrim(str_replace(["\r\n", "\r"], "\n", $stdout), "\n");
            $category = is_string($case['category'] ?? null) ? $case['category'] : 'typical';

            $verifiedCases[] = [
                'stdin'           => (string) ($case['stdin'] ?? ''),
                'expected_stdout' => $stdout,
                'is_hidden'       => array_key_exists('is_hidden', $case) ? (bool) $case['is_hidden'] : ($category !== 'typical'),
                'compare_mode'    => is_string($case['compare_mode'] ?? null) ? $case['compare_mode'] : 'trim',
                'category'        => $category,
                'reason'          => (string) ($case['reason'] ?? ''),
                'weight'          => max(1, (int) ($case['weight'] ?? 1)),
                'status'          => is_string($case['status'] ?? null) ? $case['status'] : 'draft',
                'source'          => is_string($case['source'] ?? null) ? $case['source'] : 'ai_suggested',
                'verified'        => true,
                'time_ms'         => self::extractTimeMs($result),
                'memory_kb'       => self::extractMemoryKb($result),
            ];
        }

        $draft['test_cases'] = $verifiedCases;

        return [
            'draft'        => $draft,
            'verification' => [
                'passed'             => $verifiedCases !== [] && $discarded === [],
                'total_submitted'    => count($rawTests),
                'verified_count'     => count($verifiedCases),
                'discarded_count'    => count($discarded),
                'discarded'          => $discarded,
                'compile_output'     => null,
                'auto_repaired'      => $autoRepaired,
                'repair_attempted'   => $repairAttempted,
                'repair_summary'     => $repairSummary,
                'judge0_language_id' => $judge0LanguageId,
                'language_slug'      => (string) $languageProfile['slug'],
                'verified_at'        => $verifiedAt,
            ],
            'ai_logs' => $aiLogs,
        ];
    }

    /**
     * @param array<string,mixed> $draft
     * @param array<string,mixed> $exercise
     * @param array<string,mixed> $languageProfile
     * @param list<string>        $stdins
     * @param array<string,mixed> $limits
     * @return array{
     *     repaired: bool,
     *     exercise: ?array<string,mixed>,
     *     judged: ?array<int,array<string,mixed>>,
     *     summary: string,
     *     ai_logs: list<array<string,mixed>>
     * }
     */
    private function attemptCompileRepair(
        array $draft,
        array $exercise,
        string $brokenReference,
        string $compileOutput,
        array $languageProfile,
        int $judge0LanguageId,
        string $difficultyLevel,
        array $stdins,
        array $limits
    ): array {
        $ai = $this->ai;
        $model = $ai->model();
        $systemPrompt = ComposerRepairPrompt::systemPrompt($languageProfile, $difficultyLevel);
        $userMessage = ComposerRepairPrompt::userMessage(
            (string) ($exercise['instructions_md'] ?? ''),
            $brokenReference,
            isset($exercise['starter_code']) ? (string) $exercise['starter_code'] : null,
            $compileOutput
        );

        try {
            $response = $ai->generate($systemPrompt, $userMessage, [
                'thinking'          => 'low',
                'max_output_tokens' => 4096,
            ]);
        } catch (AiUnavailableException $e) {
            return [
                'repaired' => false,
                'exercise' => null,
                'judged'   => null,
                'summary'  => 'Automatic compiler repair was skipped because the AI service was unavailable.',
                'ai_logs'  => [[
                    'model'          => $model,
                    'prompt_version' => ComposerRepairPrompt::VERSION,
                    'input_tokens'   => 0,
                    'output_tokens'  => 0,
                    'status'         => 'error',
                    'response'       => ['mode' => 'auto_repair', 'error' => mb_substr($e->getMessage(), 0, 250)],
                ]],
            ];
        }

        $inputTokens = (int) ($response['input_tokens'] ?? 0);
        $outputTokens = (int) ($response['output_tokens'] ?? 0);

        try {
            $patched = ComposerPatchValidator::applyPatch((string) ($response['text'] ?? ''), $draft, $languageProfile);
        } catch (InvalidArgumentException $e) {
            return [
                'repaired' => false,
                'exercise' => null,
                'judged'   => null,
                'summary'  => 'Automatic compiler repair returned an unexpected format.',
                'ai_logs'  => [[
                    'model'          => $model,
                    'prompt_version' => ComposerRepairPrompt::VERSION,
                    'input_tokens'   => $inputTokens,
                    'output_tokens'  => $outputTokens,
                    'status'         => 'invalid',
                    'response'       => ['mode' => 'auto_repair', 'error' => $e->getMessage()],
                ]],
            ];
        }

        // Only accept exercise updates from the repair step; never let repair alter lesson/quiz/tests.
        $candidateExercise = $patched['draft']['exercise'] ?? null;
        $candidateRef = trim((string) ($candidateExercise['reference_solution'] ?? ''));

        if (
            !in_array('exercise', $patched['updated_sections'], true)
            || !is_array($candidateExercise)
            || $candidateRef === ''
            || $candidateRef === $brokenReference
        ) {
            return [
                'repaired' => false,
                'exercise' => null,
                'judged'   => null,
                'summary'  => 'Automatic compiler repair did not produce a changed reference solution.',
                'ai_logs'  => [[
                    'model'          => $model,
                    'prompt_version' => ComposerRepairPrompt::VERSION,
                    'input_tokens'   => $inputTokens,
                    'output_tokens'  => $outputTokens,
                    'status'         => 'invalid',
                    'response'       => ['mode' => 'auto_repair', 'error' => 'unchanged_or_missing_solution'],
                ]],
            ];
        }

        $secondJudged = $this->runJudgeChecked($candidateRef, $judge0LanguageId, $stdins, $limits);
        $secondCompileError = self::extractCompileError($secondJudged);
        $repaired = $secondCompileError === null;

        return [
            'repaired' => $repaired,
            'exercise' => $repaired ? $candidateExercise : null,
            'judged'   => $repaired ? $secondJudged : null,
            'summary'  => $repaired
                ? $patched['reply']
                : 'Attempted one automatic compiler fix, but the code still failed to compile.',
            'ai_logs'  => [[
                'model'          => $model,
                'prompt_version' => ComposerRepairPrompt::VERSION,
                'input_tokens'   => $inputTokens,
                'output_tokens'  => $outputTokens,
                'status'         => 'ok',
                'response'       => [
                    'mode'     => 'auto_repair',
                    'language' => (string) $languageProfile['slug'],
                    'repaired' => $repaired,
                ],
            ]],
        ];
    }

    /**
     * @param list<string>        $stdins
     * @param array<string,mixed> $limits
     * @return list<array<string,mixed>>
     */
    private function runJudgeChecked(string $code, int $judge0LanguageId, array $stdins, array $limits): array
    {
        $judged = $this->judge->runMany($code, $judge0LanguageId, $stdins, $limits);
        if (count($judged) !== count($stdins)) {
            throw new JudgeUnavailableException('The code runner returned an unexpected number of results.');
        }

        return array_values($judged);
    }

    /** @param list<array<string,mixed>> $judged */
    private static function extractCompileError(array $judged): ?string
    {
        foreach ($judged as $result) {
            if ((int) ($result['status_id'] ?? 0) === 6) {
                $raw = ExerciseGrader::clean((string) ($result['compile_output'] ?? ''));
                if ($raw === '') {
                    $raw = ExerciseGrader::clean((string) ($result['stderr'] ?? ''));
                }
                return $raw === '' ? 'Compilation failed.' : mb_substr($raw, 0, 2500);
            }
        }

        return null;
    }

    private static function failureLabel(int $statusId): string
    {
        if ($statusId === 5) {
            return 'timeout';
        }
        if ($statusId >= 7 && $statusId <= 12) {
            return 'runtime_error';
        }

        return 'sandbox_error';
    }

    /** @param array<string,mixed> $result */
    private static function extractTimeMs(array $result): ?int
    {
        if (isset($result['time_ms']) && is_numeric($result['time_ms'])) {
            return (int) round((float) $result['time_ms']);
        }
        if (isset($result['time']) && is_numeric($result['time'])) {
            return (int) round(((float) $result['time']) * 1000);
        }

        return null;
    }

    /** @param array<string,mixed> $result */
    private static function extractMemoryKb(array $result): ?int
    {
        if (isset($result['memory_kb']) && is_numeric($result['memory_kb'])) {
            return (int) round((float) $result['memory_kb']);
        }
        if (isset($result['memory']) && is_numeric($result['memory'])) {
            return (int) round((float) $result['memory']);
        }

        return null;
    }
}