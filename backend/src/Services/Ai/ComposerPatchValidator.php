<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\ExerciseFormValidator;
use CodeLingo\Support\QuizQuestionValidator;
use InvalidArgumentException;

/**
 * Parses a structured AI composer reply and merges only the changed sections
 * into the session draft, reusing CodeLingo's existing quiz, exercise and test validators.
 */
final class ComposerPatchValidator
{
    public const MAX_TEST_CASES = 20;
    private const MAX_QUESTIONS = 20;

    /**
     * @param array<string,mixed> $currentDraft
     * @param array<string,mixed> $languageProfile output of LanguageProfileRegistry::forSlug()
     * @return array{
     *     reply: string,
     *     draft: array<string,mixed>,
     *     updated_sections: list<string>,
     *     warnings: list<string>,
     *     invalidates_verification: bool
     * }
     *
     * @throws InvalidArgumentException when the AI reply is not a valid top-level JSON object
     */
    public static function applyPatch(string $rawText, array $currentDraft, array $languageProfile): array
    {
        $cleaned = self::stripCodeFences($rawText);
        $decoded = json_decode($cleaned, true);

        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('AI response was not a valid JSON object.');
        }

        $reply = is_string($decoded['reply'] ?? null) && trim($decoded['reply']) !== ''
            ? self::clip(trim($decoded['reply']), 1000)
            : 'Updated the draft.';

        $changes = $decoded['changes'] ?? [];
        if (!is_array($changes) || ($changes !== [] && array_is_list($changes))) {
            throw new InvalidArgumentException('AI response "changes" must be a JSON object.');
        }

        $draft = self::normaliseDraft($currentDraft);
        $updatedSections = [];
        $warnings = [];
        $invalidatesVerification = false;

        // 1. Optional section removals
        if (isset($changes['remove_sections']) && is_array($changes['remove_sections'])) {
            foreach ($changes['remove_sections'] as $section) {
                if (!is_string($section)) {
                    continue;
                }
                if ($section === 'quiz' && $draft['quiz'] !== null) {
                    $draft['quiz'] = null;
                    $updatedSections[] = 'quiz';
                } elseif ($section === 'exercise' && $draft['exercise'] !== null) {
                    $draft['exercise'] = null;
                    $draft['test_cases'] = [];
                    $updatedSections[] = 'exercise';
                    $updatedSections[] = 'test_cases';
                    $invalidatesVerification = true;
                } elseif ($section === 'test_cases' && $draft['test_cases'] !== []) {
                    $draft['test_cases'] = [];
                    $updatedSections[] = 'test_cases';
                    $invalidatesVerification = true;
                }
            }
        }

        // 2. Lesson patch
        if (isset($changes['lesson']) && is_array($changes['lesson'])) {
            $lessonResult = self::patchLesson($draft['lesson'], $changes['lesson']);
            if ($lessonResult['lesson'] !== null) {
                $draft['lesson'] = $lessonResult['lesson'];
                $updatedSections[] = 'lesson';
            }
            $warnings = array_merge($warnings, $lessonResult['warnings']);
        }

        // 3. Quiz patch
        if (isset($changes['quiz']) && is_array($changes['quiz'])) {
            $fallbackTitle = isset($draft['lesson']['title'])
                ? $draft['lesson']['title'] . ' Quiz'
                : $languageProfile['display_name'] . ' Quiz';
            $quizResult = self::patchQuiz($draft['quiz'], $changes['quiz'], $fallbackTitle);
            if ($quizResult['quiz'] !== null) {
                $draft['quiz'] = $quizResult['quiz'];
                $updatedSections[] = 'quiz';
            }
            $warnings = array_merge($warnings, $quizResult['warnings']);
        }

        // 4. Exercise patch
        if (isset($changes['exercise']) && is_array($changes['exercise'])) {
            $prevExercise = $draft['exercise'];
            $exResult = self::patchExercise($prevExercise, $changes['exercise'], $languageProfile);
            if ($exResult['exercise'] !== null) {
                $draft['exercise'] = $exResult['exercise'];
                $updatedSections[] = 'exercise';

                if (self::exerciseChangeInvalidatesTests($prevExercise, $exResult['exercise'])) {
                    $invalidatesVerification = true;
                    $draft['test_cases'] = self::markTestsUnverified($draft['test_cases']);
                }
            }
            $warnings = array_merge($warnings, $exResult['warnings']);
        }

        // 5. Test inputs (replace all)
        if (array_key_exists('test_inputs', $changes) && is_array($changes['test_inputs'])) {
            $testResult = self::normaliseTestInputs($changes['test_inputs'], [], self::MAX_TEST_CASES);
            $draft['test_cases'] = $testResult['cases'];
            $updatedSections[] = 'test_cases';
            $invalidatesVerification = true;
            $warnings = array_merge($warnings, $testResult['warnings']);
        }

        // 6. Test inputs (append unique)
        if (array_key_exists('add_test_inputs', $changes) && is_array($changes['add_test_inputs'])) {
            $existingStdins = array_map(
                static fn (array $t): string => (string) $t['stdin'],
                $draft['test_cases']
            );
            $remaining = max(0, self::MAX_TEST_CASES - count($draft['test_cases']));
            if ($remaining === 0) {
                $warnings[] = 'Test case limit (' . self::MAX_TEST_CASES . ') reached; new inputs were skipped.';
            } else {
                $appendResult = self::normaliseTestInputs($changes['add_test_inputs'], $existingStdins, $remaining);
                if ($appendResult['cases'] !== []) {
                    $draft['test_cases'] = array_merge($draft['test_cases'], $appendResult['cases']);
                    $updatedSections[] = 'test_cases';
                    $invalidatesVerification = true;
                }
                $warnings = array_merge($warnings, $appendResult['warnings']);
            }
        }

        return [
            'reply'                    => $reply,
            'draft'                    => $draft,
            'updated_sections'         => array_values(array_unique($updatedSections)),
            'warnings'                 => array_values(array_unique($warnings)),
            'invalidates_verification' => $invalidatesVerification,
        ];
    }

    /** @return array{lesson: ?array, quiz: ?array, exercise: ?array, test_cases: list<array>} */
    public static function emptyDraft(): array
    {
        return [
            'lesson'     => null,
            'quiz'       => null,
            'exercise'   => null,
            'test_cases' => [],
        ];
    }

    /** @return array{lesson: ?array, quiz: ?array, exercise: ?array, test_cases: list<array>} */
    private static function normaliseDraft(array $raw): array
    {
        return [
            'lesson'     => isset($raw['lesson']) && is_array($raw['lesson']) ? $raw['lesson'] : null,
            'quiz'       => isset($raw['quiz']) && is_array($raw['quiz']) ? $raw['quiz'] : null,
            'exercise'   => isset($raw['exercise']) && is_array($raw['exercise']) ? $raw['exercise'] : null,
            'test_cases' => isset($raw['test_cases']) && is_array($raw['test_cases']) ? array_values($raw['test_cases']) : [],
        ];
    }

    /** @return array{lesson: ?array, warnings: list<string>} */
    private static function patchLesson(?array $existing, array $patch): array
    {
        $warnings = [];
        $title = array_key_exists('title', $patch) && is_string($patch['title'])
            ? trim($patch['title'])
            : (string) ($existing['title'] ?? '');
        $contentMd = array_key_exists('content_md', $patch) && is_string($patch['content_md'])
            ? str_replace(["\r\n", "\r"], "\n", trim($patch['content_md']))
            : (string) ($existing['content_md'] ?? '');
        $xpRaw = $patch['xp_reward'] ?? ($existing['xp_reward'] ?? 10);
        $xpReward = is_numeric($xpRaw) ? max(0, min(500, (int) $xpRaw)) : 10;

        if (mb_strlen($title) < 3) {
            $warnings[] = 'Skipped lesson update because the title was missing or too short.';
            return ['lesson' => null, 'warnings' => $warnings];
        }
        if (mb_strlen($title) > 200) {
            $title = mb_substr($title, 0, 200);
        }
        if (mb_strlen($contentMd) < 10) {
            $warnings[] = 'Skipped lesson update because content_md was missing or too short.';
            return ['lesson' => null, 'warnings' => $warnings];
        }
        if (mb_strlen($contentMd) > 50000) {
            $contentMd = mb_substr($contentMd, 0, 50000);
            $warnings[] = 'Lesson Markdown was clipped to 50,000 characters.';
        }

        return [
            'lesson' => [
                'title'      => $title,
                'content_md' => $contentMd,
                'xp_reward'  => $xpReward,
            ],
            'warnings' => $warnings,
        ];
    }

    /** @return array{quiz: ?array, warnings: list<string>} */
    private static function patchQuiz(?array $existing, array $patch, string $fallbackTitle): array
    {
        $warnings = [];
        $title = array_key_exists('title', $patch) && is_string($patch['title']) && trim($patch['title']) !== ''
            ? self::clip(trim($patch['title']), 200)
            : (string) ($existing['title'] ?? self::clip($fallbackTitle, 200));

        $passRaw = $patch['pass_percent'] ?? ($existing['pass_percent'] ?? 70);
        $passPercent = is_numeric($passRaw) ? max(1, min(100, (int) $passRaw)) : 70;

        $questions = $existing['questions'] ?? [];
        if (array_key_exists('questions', $patch)) {
            if (!is_array($patch['questions'])) {
                $warnings[] = 'Skipped quiz questions because the AI did not return an array.';
            } else {
                $validQuestions = [];
                $skipped = 0;

                foreach ($patch['questions'] as $rawQ) {
                    if (!is_array($rawQ)) {
                        $skipped++;
                        continue;
                    }
                    try {
                        $clean = QuizQuestionValidator::validate($rawQ, true);
                        $clean['order_no'] = count($validQuestions) + 1;
                        $validQuestions[] = $clean;
                    } catch (ApiException) {
                        $skipped++;
                    }
                    if (count($validQuestions) >= self::MAX_QUESTIONS) {
                        break;
                    }
                }

                if ($skipped > 0) {
                    $warnings[] = "Skipped {$skipped} invalid quiz question(s) returned by the AI.";
                }

                if ($validQuestions !== []) {
                    $questions = $validQuestions;
                } elseif ($existing === null) {
                    return ['quiz' => null, 'warnings' => $warnings];
                }
            }
        }

        if (mb_strlen($title) < 3) {
            $title = 'Lesson Quiz';
        }

        return [
            'quiz' => [
                'title'        => $title,
                'pass_percent' => $passPercent,
                'questions'    => array_values($questions),
            ],
            'warnings' => $warnings,
        ];
    }

    /** @return array{exercise: ?array, warnings: list<string>} */
    private static function patchExercise(?array $existing, array $patch, array $languageProfile): array
    {
        $warnings = [];
        $candidate = [
            'title'              => $patch['title'] ?? ($existing['title'] ?? ''),
            'instructions_md'    => $patch['instructions_md'] ?? ($existing['instructions_md'] ?? ''),
            'starter_code'       => $patch['starter_code'] ?? ($existing['starter_code'] ?? $languageProfile['starter_template']),
            'reference_solution' => $patch['reference_solution'] ?? ($existing['reference_solution'] ?? null),
            'difficulty'         => $patch['difficulty'] ?? ($existing['difficulty'] ?? 'easy'),
            'xp_reward'          => $patch['xp_reward'] ?? ($existing['xp_reward'] ?? 25),
            'time_limit_ms'      => $patch['time_limit_ms'] ?? ($existing['time_limit_ms'] ?? $languageProfile['default_time_limit_ms']),
            'memory_limit_kb'    => $patch['memory_limit_kb'] ?? ($existing['memory_limit_kb'] ?? $languageProfile['default_memory_limit_kb']),
        ];

        try {
            $clean = ExerciseFormValidator::validateExercise($candidate, false);
        } catch (ApiException $e) {
            $errors = array_values($e->fields);
            $firstError = $errors !== [] ? (string) $errors[0] : $e->getMessage();
            $warnings[] = 'Skipped exercise update: ' . $firstError;
            return ['exercise' => null, 'warnings' => $warnings];
        }

        unset($clean['lesson_id'], $clean['language_id']);

        return ['exercise' => $clean, 'warnings' => $warnings];
    }

    /**
     * Converts raw AI test inputs into unverified draft cases.
     * Any expected_stdout field supplied by the AI is intentionally discarded.
     *
     * @param list<mixed>  $rawInputs
     * @param list<string> $existingStdins
     * @return array{cases: list<array<string,mixed>>, warnings: list<string>}
     */
    private static function normaliseTestInputs(array $rawInputs, array $existingStdins, int $maxItems): array
    {
        $seen = [];
        foreach ($existingStdins as $s) {
            $seen[self::normaliseNewlines((string) $s)] = true;
        }

        $cases = [];
        $skippedDup = 0;
        $skippedInvalid = 0;

        foreach ($rawInputs as $item) {
            if (!is_array($item) || !array_key_exists('stdin', $item) || !is_string($item['stdin'])) {
                $skippedInvalid++;
                continue;
            }

            $stdin = self::normaliseNewlines($item['stdin']);
            if (strlen($stdin) > TestGenValidator::MAX_STDIN_BYTES) {
                $skippedInvalid++;
                continue;
            }
            if (isset($seen[$stdin])) {
                $skippedDup++;
                continue;
            }

            $category = is_string($item['category'] ?? null)
                ? strtolower(trim($item['category']))
                : '';
            if (!in_array($category, TestGenValidator::ALLOWED_CATEGORIES, true)) {
                $skippedInvalid++;
                continue;
            }

            $reason = is_string($item['reason'] ?? null)
                ? self::clip(trim((string) preg_replace('/\s+/', ' ', $item['reason'])), 250)
                : '';

            $seen[$stdin] = true;
            $cases[] = [
                'stdin'           => $stdin,
                'expected_stdout' => null, // Filled only by Judge0 in Phase 11.
                'is_hidden'       => $category !== 'typical',
                'compare_mode'    => 'trim',
                'category'        => $category,
                'reason'          => $reason,
                'weight'          => 1,
                'status'          => 'draft',
                'source'          => 'ai_suggested',
                'verified'        => false,
            ];

            if (count($cases) >= $maxItems) {
                break;
            }
        }

        $warnings = [];
        if ($skippedDup > 0) {
            $warnings[] = "Skipped {$skippedDup} duplicate test input(s).";
        }
        if ($skippedInvalid > 0) {
            $warnings[] = "Skipped {$skippedInvalid} invalid test input(s).";
        }

        return ['cases' => $cases, 'warnings' => $warnings];
    }

    private static function exerciseChangeInvalidatesTests(?array $prev, array $next): bool
    {
        if ($prev === null) {
            return true;
        }

        return ($prev['reference_solution'] ?? null) !== ($next['reference_solution'] ?? null)
            || (int) ($prev['time_limit_ms'] ?? 0) !== (int) ($next['time_limit_ms'] ?? 0)
            || (int) ($prev['memory_limit_kb'] ?? 0) !== (int) ($next['memory_limit_kb'] ?? 0);
    }

    /**
     * @param list<array<string,mixed>> $tests
     * @return list<array<string,mixed>>
     */
    private static function markTestsUnverified(array $tests): array
    {
        return array_map(static function (array $test): array {
            $test['verified'] = false;
            return $test;
        }, $tests);
    }

    private static function stripCodeFences(string $raw): string
    {
        $text = trim($raw);
        $fence = str_repeat('`', 3);
        $pattern = '/^' . $fence . '(?:json)?\s*\R(.*?)\R' . $fence . '$/is';
        if (preg_match($pattern, $text, $match) === 1) {
            return trim($match[1]);
        }

        return $text;
    }

    private static function normaliseNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private static function clip(string $text, int $maxChars): string
    {
        return mb_strlen($text) > $maxChars ? mb_substr($text, 0, $maxChars) : $text;
    }
}