<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/**
 * Validates coding exercise and test-case payloads and computes the publish checklist.
 * Pure class (no database calls) so it is easy to unit test.
 */
final class ExerciseFormValidator
{
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];
    public const COMPARE_MODES = ['exact', 'trim', 'tokens', 'float_tol'];
    public const CATEGORIES = ['typical', 'boundary', 'edge', 'tricky'];
    public const TEST_STATUSES = ['draft', 'approved'];

    public const MIN_APPROVED_TO_PUBLISH = 3;
    public const RECOMMENDED_TOTAL_TESTS = 5;
    public const RECOMMENDED_HIDDEN_PERCENT = 40;

    private const MAX_CODE_BYTES = 20000;
    private const MAX_IO_BYTES = 4096;

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function validateExercise(array $input, bool $requireLessonId = true): array
    {
        $v = new Validator($input);

        $lessonId = $requireLessonId
            ? $v->intRange('lesson_id', 1, 1000000, 'Lesson')
            : null;
        $title = $v->text('title', 3, 200, 'Title');
        $instructionsMd = $v->text('instructions_md', 10, 50000, 'Instructions');
        $starterCode = self::validateCode($input, 'starter_code', 'Starter code', $v);
        $referenceSolution = self::validateCode($input, 'reference_solution', 'Reference solution', $v);
        $languageId = array_key_exists('language_id', $input) && $input['language_id'] !== '' && $input['language_id'] !== null
            ? $v->intRange('language_id', 1, 1000, 'Language')
            : null;
        $difficulty = array_key_exists('difficulty', $input) && $input['difficulty'] !== '' && $input['difficulty'] !== null
            ? $v->inList('difficulty', self::DIFFICULTIES, 'Difficulty')
            : 'easy';
        $xpReward = array_key_exists('xp_reward', $input) && $input['xp_reward'] !== '' && $input['xp_reward'] !== null
            ? $v->intRange('xp_reward', 0, 500, 'XP reward')
            : 25;
        $timeLimitMs = array_key_exists('time_limit_ms', $input) && $input['time_limit_ms'] !== '' && $input['time_limit_ms'] !== null
            ? $v->intRange('time_limit_ms', 500, 15000, 'Time limit (ms)')
            : 5000;
        $memoryLimitKb = array_key_exists('memory_limit_kb', $input) && $input['memory_limit_kb'] !== '' && $input['memory_limit_kb'] !== null
            ? $v->intRange('memory_limit_kb', 32768, 524288, 'Memory limit (KB)')
            : 262144;

        $v->throwIfFailed();

        return [
            'lesson_id'          => $lessonId,
            'title'              => (string) $title,
            'instructions_md'    => (string) $instructionsMd,
            'starter_code'       => $starterCode,
            'reference_solution' => $referenceSolution,
            'language_id'        => $languageId,
            'difficulty'         => (string) $difficulty,
            'xp_reward'          => (int) $xpReward,
            'time_limit_ms'      => (int) $timeLimitMs,
            'memory_limit_kb'    => (int) $memoryLimitKb,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function validateTestCase(array $input): array
    {
        $v = new Validator($input);

        // stdin can be empty (e.g. a program that prints a greeting with no input).
        $stdin = self::validateIo($input, 'stdin', 'Input (stdin)', true, $v);
        $expectedStdout = self::validateIo($input, 'expected_stdout', 'Expected output', false, $v);

        $isHidden = array_key_exists('is_hidden', $input)
            ? $v->bool('is_hidden', 'Hidden flag')
            : false;
        $weight = array_key_exists('weight', $input) && $input['weight'] !== '' && $input['weight'] !== null
            ? $v->intRange('weight', 1, 100, 'Weight')
            : 1;
        $compareMode = array_key_exists('compare_mode', $input) && $input['compare_mode'] !== '' && $input['compare_mode'] !== null
            ? $v->inList('compare_mode', self::COMPARE_MODES, 'Compare mode')
            : 'trim';
        $status = array_key_exists('status', $input) && $input['status'] !== '' && $input['status'] !== null
            ? $v->inList('status', self::TEST_STATUSES, 'Status')
            : 'approved';
        $orderNo = array_key_exists('order_no', $input) && $input['order_no'] !== '' && $input['order_no'] !== null
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : null;

        $category = null;
        if (array_key_exists('category', $input) && $input['category'] !== null && $input['category'] !== '') {
            $category = $v->inList('category', self::CATEGORIES, 'Category');
        }

        $v->throwIfFailed();

        return [
            'stdin'           => (string) $stdin,
            'expected_stdout' => (string) $expectedStdout,
            'is_hidden'       => (bool) $isHidden,
            'weight'          => (int) $weight,
            'compare_mode'    => (string) $compareMode,
            'category'        => $category,
            'status'          => (string) $status,
            'order_no'        => $orderNo,
        ];
    }

    /**
     * Computes publish readiness and spec recommendations from the exercise and its tests.
     *
     * @param list<array<string,mixed>> $tests
     * @return array<string,mixed>
     */
    public static function buildChecklist(?string $referenceSolution, array $tests): array
    {
        $hasReference = trim((string) $referenceSolution) !== '';
        $approvedCount = 0;
        $draftCount = 0;
        $hiddenApprovedCount = 0;
        $hasBoundary = false;

        foreach ($tests as $test) {
            if (($test['status'] ?? 'draft') === 'approved') {
                $approvedCount++;
                if ((bool) ($test['is_hidden'] ?? false)) {
                    $hiddenApprovedCount++;
                }
                if (($test['category'] ?? null) === 'boundary') {
                    $hasBoundary = true;
                }
            } else {
                $draftCount++;
            }
        }

        $hiddenPercent = $approvedCount > 0
            ? (int) round(($hiddenApprovedCount / $approvedCount) * 100)
            : 0;

        return [
            'has_reference_solution'     => $hasReference,
            'total_tests'                => count($tests),
            'approved_count'             => $approvedCount,
            'draft_count'                => $draftCount,
            'hidden_approved_count'      => $hiddenApprovedCount,
            'hidden_percent'             => $hiddenPercent,
            'has_boundary_case'          => $hasBoundary,
            'min_approved_required'      => self::MIN_APPROVED_TO_PUBLISH,
            'recommended_total'          => self::RECOMMENDED_TOTAL_TESTS,
            'recommended_hidden_percent' => self::RECOMMENDED_HIDDEN_PERCENT,
            'meets_minimum'              => $hasReference && $approvedCount >= self::MIN_APPROVED_TO_PUBLISH,
        ];
    }

    /** Keeps leading indentation intact; normalises line endings only. */
    private static function validateCode(array $input, string $field, string $label, Validator $v): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }
        if (!is_string($input[$field])) {
            $v->addError($field, "$label must be text.");
            return null;
        }

        $code = str_replace(["\r\n", "\r"], "\n", $input[$field]);
        if (trim($code) === '') {
            return null;
        }
        if (strlen($code) > self::MAX_CODE_BYTES) {
            $v->addError($field, "$label must be at most 20 KB.");
            return null;
        }

        return trim($code, "\n");
    }

    /** Normalises line endings while preserving trailing spaces (needed for `exact` compare mode). */
    private static function validateIo(
        array $input,
        string $field,
        string $label,
        bool $allowMissing,
        Validator $v
    ): ?string {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            if ($allowMissing) {
                return '';
            }
            $v->addError($field, "$label is required.");
            return null;
        }
        if (!is_string($input[$field])) {
            $v->addError($field, "$label must be text.");
            return null;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $input[$field]);
        if (strlen($text) > self::MAX_IO_BYTES) {
            $v->addError($field, "$label must be at most 4 KB.");
            return null;
        }

        return $text;
    }
}