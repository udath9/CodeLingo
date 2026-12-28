<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use InvalidArgumentException;

/**
 * Parses and validates JSON returned by the AI test-case generator.
 * Enforces stdin size limits, removes duplicates, and discards any AI-supplied expected outputs.
 */
final class TestGenValidator
{
    public const MAX_STDIN_BYTES = 1024;
    public const ALLOWED_CATEGORIES = ['typical', 'boundary', 'edge', 'tricky'];

    /**
     * @param list<string> $existingStdins inputs already saved on the exercise
     * @return array{
     *     cases: list<array{stdin: string, category: string, reason: string}>,
     *     skipped_duplicates: int,
     *     skipped_invalid: int
     * }
     *
     * @throws InvalidArgumentException when the AI output is not valid JSON or has the wrong shape
     */
    public static function parse(string $rawText, array $existingStdins = [], int $maxItems = 15): array
    {
        $cleaned = self::stripCodeFences($rawText);
        $decoded = json_decode($cleaned, true);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('AI response was not valid JSON.');
        }

        // Defensively unwrap {"tests": [...]} or {"test_cases": [...]} if a model wraps the array.
        if (!array_is_list($decoded)) {
            $wrapped = $decoded['tests'] ?? $decoded['test_cases'] ?? $decoded['cases'] ?? null;
            if (!is_array($wrapped) || !array_is_list($wrapped)) {
                throw new InvalidArgumentException('AI response must be a JSON array of test cases.');
            }
            $decoded = $wrapped;
        }

        $seen = [];
        foreach ($existingStdins as $existing) {
            $seen[self::normaliseStdin((string) $existing)] = true;
        }

        $cases = [];
        $skippedDuplicates = 0;
        $skippedInvalid = 0;

        foreach ($decoded as $item) {
            if (!is_array($item) || !array_key_exists('stdin', $item) || !is_string($item['stdin'])) {
                $skippedInvalid++;
                continue;
            }

            $stdin = self::normaliseStdin($item['stdin']);
            if (strlen($stdin) > self::MAX_STDIN_BYTES) {
                $skippedInvalid++;
                continue;
            }

            if (isset($seen[$stdin])) {
                $skippedDuplicates++;
                continue;
            }

            $category = is_string($item['category'] ?? null)
                ? strtolower(trim($item['category']))
                : '';
            if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
                $skippedInvalid++;
                continue;
            }

            $reason = is_string($item['reason'] ?? null)
                ? trim((string) preg_replace('/\s+/', ' ', $item['reason']))
                : '';
            if (mb_strlen($reason) > 250) {
                $reason = mb_substr($reason, 0, 247) . '...';
            }

            // Explicitly keep only stdin, category and reason — never accept AI expected outputs.
            $seen[$stdin] = true;
            $cases[] = [
                'stdin'    => $stdin,
                'category' => $category,
                'reason'   => $reason,
            ];

            if (count($cases) >= $maxItems) {
                break;
            }
        }

        if ($cases === [] && $skippedDuplicates === 0) {
            throw new InvalidArgumentException('AI response contained no valid test inputs.');
        }

        return [
            'cases'              => $cases,
            'skipped_duplicates' => $skippedDuplicates,
            'skipped_invalid'    => $skippedInvalid,
        ];
    }

    private static function stripCodeFences(string $raw): string
    {
        $text = trim($raw);
        if (preg_match('/^```(?:json)?\s*\R(.*?)\R```$/is', $text, $match) === 1) {
            return trim($match[1]);
        }

        return $text;
    }

    private static function normaliseStdin(string $stdin): string
    {
        return str_replace(["\r\n", "\r"], "\n", $stdin);
    }
}