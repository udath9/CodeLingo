<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\ExerciseFormValidator;
use CodeLingo\Support\QuizQuestionValidator;

/**
 * Pure validation and normalisation before committing a composer draft to live tables.
 * Enforces stricter guardrails when publishing (is_published = 1).
 */
final class ComposerCommitGuard
{
    public const MIN_PUBLISH_TESTS = 3;

    /**
     * @param array<string,mixed>      $draft
     * @param array<string,mixed>|null $lastVerification
     * @param array<string,mixed>      $languageProfile
     * @return array{
     *     lesson: array{title: string, content_md: string, xp_reward: int},
     *     quiz: ?array{title: string, pass_percent: int, total_marks: int, questions: list<array<string,mixed>>},
     *     exercise: ?array<string,mixed>,
     *     test_cases: list<array<string,mixed>>
     * }
     *
     * @throws ApiException with HTTP 422 when the bundle cannot be saved or published
     */
    public static function validate(
        array $draft,
        ?array $lastVerification,
        array $languageProfile,
        int $expectedJudge0LanguageId,
        bool $publish
    ): array {
        $lesson = self::validateLesson($draft['lesson'] ?? null);
        $quiz = self::validateQuiz($draft['quiz'] ?? null, $publish);
        $exercise = self::validateExercise($draft['exercise'] ?? null, $languageProfile, $publish);
        $testCases = self::validateTestCases(
            $exercise,
            $draft['test_cases'] ?? [],
            $lastVerification,
            $expectedJudge0LanguageId,
            $publish
        );

        return [
            'lesson'     => $lesson,
            'quiz'       => $quiz,
            'exercise'   => $exercise,
            'test_cases' => $testCases,
        ];
    }

    /** @return array{title: string, content_md: string, xp_reward: int} */
    private static function validateLesson(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new ApiException(
                'missing_lesson',
                'Add lesson content before saving or publishing this bundle.',
                422,
                ['lesson' => 'Lesson content is required.']
            );
        }

        $title = is_string($raw['title'] ?? null) ? trim($raw['title']) : '';
        $contentMd = is_string($raw['content_md'] ?? null)
            ? str_replace(["\r\n", "\r"], "\n", trim($raw['content_md']))
            : '';
        $xpRaw = $raw['xp_reward'] ?? 10;
        $xpReward = is_numeric($xpRaw) ? (int) $xpRaw : 10;

        $fields = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 200) {
            $fields['lesson.title'] = 'Lesson title must be between 3 and 200 characters.';
        }
        if (mb_strlen($contentMd) < 10 || mb_strlen($contentMd) > 50000) {
            $fields['lesson.content_md'] = 'Lesson Markdown must be between 10 and 50,000 characters.';
        }
        if ($xpReward < 0 || $xpReward > 500) {
            $fields['lesson.xp_reward'] = 'Lesson XP reward must be between 0 and 500.';
        }

        if ($fields !== []) {
            throw new ApiException('validation_failed', 'Please fix the lesson fields before committing.', 422, $fields);
        }

        return [
            'title'      => $title,
            'content_md' => $contentMd,
            'xp_reward'  => $xpReward,
        ];
    }

    /**
     * @return array{title: string, pass_percent: int, total_marks: int, questions: list<array<string,mixed>>}|null
     */
    private static function validateQuiz(mixed $raw, bool $publish): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            throw new ApiException(
                'validation_failed',
                'Quiz draft format is invalid.',
                422,
                ['quiz' => 'Quiz must be an object.']
            );
        }

        $title = is_string($raw['title'] ?? null) ? trim($raw['title']) : '';
        $passRaw = $raw['pass_percent'] ?? 70;
        $passPercent = is_numeric($passRaw) ? (int) $passRaw : 70;

        if (mb_strlen($title) < 3 || mb_strlen($title) > 200) {
            throw new ApiException(
                'validation_failed',
                'Quiz title must be between 3 and 200 characters.',
                422,
                ['quiz.title' => 'Quiz title must be between 3 and 200 characters.']
            );
        }
        if ($passPercent < 1 || $passPercent > 100) {
            throw new ApiException(
                'validation_failed',
                'Quiz pass mark must be between 1 and 100.',
                422,
                ['quiz.pass_percent' => 'Pass mark must be between 1 and 100.']
            );
        }

        $rawQuestions = isset($raw['questions']) && is_array($raw['questions']) ? array_values($raw['questions']) : [];
        if ($publish && $rawQuestions === []) {
            throw new ApiException(
                'empty_quiz',
                'Add at least one quiz question or remove the quiz before publishing.',
                422,
                ['quiz.questions' => 'At least one question is required to publish a quiz.']
            );
        }

        $questions = [];
        $totalMarks = 0;
        foreach ($rawQuestions as $index => $rawQ) {
            if (!is_array($rawQ)) {
                throw new ApiException(
                    'validation_failed',
                    'Quiz question #' . ($index + 1) . ' is invalid.',
                    422,
                    ['quiz.questions' => 'Each question must be an object.']
                );
            }
            $clean = QuizQuestionValidator::validate($rawQ, true);
            $clean['order_no'] = $index + 1;
            $totalMarks += (int) $clean['points'];
            $questions[] = $clean;
        }

        return [
            'title'        => $title,
            'pass_percent' => $passPercent,
            'total_marks'  => $totalMarks,
            'questions'    => $questions,
        ];
    }

    /**
     * @param array<string,mixed> $languageProfile
     * @return array<string,mixed>|null
     */
    private static function validateExercise(mixed $raw, array $languageProfile, bool $publish): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            throw new ApiException(
                'validation_failed',
                'Exercise draft format is invalid.',
                422,
                ['exercise' => 'Exercise must be an object.']
            );
        }

        $candidate = [
            'title'              => $raw['title'] ?? '',
            'instructions_md'    => $raw['instructions_md'] ?? '',
            'starter_code'       => $raw['starter_code'] ?? $languageProfile['starter_template'],
            'reference_solution' => $raw['reference_solution'] ?? null,
            'difficulty'         => $raw['difficulty'] ?? 'easy',
            'xp_reward'          => $raw['xp_reward'] ?? 25,
            'time_limit_ms'      => $raw['time_limit_ms'] ?? $languageProfile['default_time_limit_ms'],
            'memory_limit_kb'    => $raw['memory_limit_kb'] ?? $languageProfile['default_memory_limit_kb'],
        ];

        try {
            $clean = ExerciseFormValidator::validateExercise($candidate, false);
        } catch (ApiException $e) {
            $errors = array_values($e->fields);
            $firstError = $errors !== [] ? (string) $errors[0] : $e->getMessage();
            throw new ApiException('validation_failed', 'Exercise invalid: ' . $firstError, 422, $e->fields);
        }

        unset($clean['lesson_id'], $clean['language_id']);

        if ($publish && trim((string) ($clean['reference_solution'] ?? '')) === '') {
            throw new ApiException(
                'missing_reference',
                'A working reference solution is required before publishing an exercise.',
                422,
                ['exercise.reference_solution' => 'Reference solution is required to publish.']
            );
        }

        return $clean;
    }

    /**
     * @param array<string,mixed>|null $exercise
     * @param mixed                    $rawTests
     * @param array<string,mixed>|null $lastVerification
     * @return list<array<string,mixed>>
     */
    private static function validateTestCases(
        ?array $exercise,
        mixed $rawTests,
        ?array $lastVerification,
        int $expectedJudge0LanguageId,
        bool $publish
    ): array {
        if ($exercise === null) {
            return [];
        }

        $cases = is_array($rawTests) ? array_values($rawTests) : [];

        if ($publish) {
            if (count($cases) < self::MIN_PUBLISH_TESTS) {
                throw new ApiException(
                    'insufficient_tests',
                    'At least ' . self::MIN_PUBLISH_TESTS . ' verified test cases are required before publishing.',
                    422,
                    ['test_cases' => 'Need at least ' . self::MIN_PUBLISH_TESTS . ' verified test cases.']
                );
            }

            if (
                !is_array($lastVerification)
                || ($lastVerification['compile_output'] ?? null) !== null
                || (int) ($lastVerification['judge0_language_id'] ?? 0) !== $expectedJudge0LanguageId
            ) {
                throw new ApiException(
                    'verification_required',
                    'Run Verify in Sandbox (Judge0) on this draft before publishing.',
                    422,
                    ['verification' => 'A clean sandbox verification matching the course language is required.']
                );
            }

            foreach ($cases as $index => $case) {
                if (
                    !is_array($case)
                    || ($case['verified'] ?? false) !== true
                    || !is_string($case['expected_stdout'] ?? null)
                ) {
                    throw new ApiException(
                        'unverified_tests',
                        'Test case #' . ($index + 1) . ' is not verified in the sandbox. Run Verify in Sandbox before publishing.',
                        422,
                        ['test_cases' => 'All test cases must pass sandbox verification before publishing.']
                    );
                }
            }
        }

        $normalised = [];
        foreach ($cases as $index => $case) {
            if (!is_array($case)) {
                continue;
            }

            $category = is_string($case['category'] ?? null) ? strtolower(trim($case['category'])) : 'typical';
            if (!in_array($category, TestGenValidator::ALLOWED_CATEGORIES, true)) {
                $category = 'typical';
            }

            $compareMode = is_string($case['compare_mode'] ?? null) ? strtolower(trim($case['compare_mode'])) : 'trim';
            if (!in_array($compareMode, ['exact', 'trim', 'ignore_whitespace'], true)) {
                $compareMode = 'trim';
            }

            $source = is_string($case['source'] ?? null) ? strtolower(trim($case['source'])) : 'ai_suggested';
            if (!in_array($source, ['manual', 'ai_suggested'], true)) {
                $source = 'ai_suggested';
            }

            $isVerified = ($case['verified'] ?? false) === true && is_string($case['expected_stdout'] ?? null);
            $expectedStdout = is_string($case['expected_stdout'] ?? null) ? $case['expected_stdout'] : '';

            $normalised[] = [
                'stdin'           => str_replace(["\r\n", "\r"], "\n", (string) ($case['stdin'] ?? '')),
                'expected_stdout' => $expectedStdout,
                'is_hidden'       => array_key_exists('is_hidden', $case) ? (bool) $case['is_hidden'] : ($category !== 'typical'),
                'weight'          => max(1, min(100, (int) ($case['weight'] ?? 1))),
                'compare_mode'    => $compareMode,
                'source'          => $source,
                'status'          => $publish ? 'approved' : 'draft',
                'category'        => $category,
                'reason'          => is_string($case['reason'] ?? null) ? $case['reason'] : '',
                'verified'        => $isVerified,
                'order_no'        => $index + 1,
            ];
        }

        return $normalised;
    }
}