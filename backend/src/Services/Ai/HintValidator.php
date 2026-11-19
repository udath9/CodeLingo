<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

/** Checks the AI's answer before anyone sees it. Anything odd is rejected. */
final class HintValidator
{
    private const CATEGORIES = ['syntax', 'logic', 'off_by_one', 'wrong_output_format', 'input_parsing', 'edge_case', 'performance', 'other'];
    private const MAX_WORDS = 150;   // the prompt asks for 120; a little slack
    private const MAX_CODE_LINES = 2;

    /**
     * @return array{hint: string, concept_to_review: string, mistake_category: string}|null null = not acceptable
     */
    public static function parse(string $text): ?array
    {
        $text = trim($text);
        $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text)); // strip accidental code fences

        $data = json_decode($text, true);
        if (!is_array($data)) {
            return null;
        }

        $hint = $data['hint'] ?? null;
        $concept = $data['concept_to_review'] ?? null;
        $category = $data['mistake_category'] ?? null;

        if (!is_string($hint) || !is_string($concept)) {
            return null;
        }
        $hint = trim($hint);
        $concept = trim($concept);
        if ($hint === '' || $concept === '' || mb_strlen($hint) > 1500) {
            return null;
        }

        $words = preg_split('/\s+/u', $hint, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) > self::MAX_WORDS) {
            return null;
        }

        // Never a complete solution: at most 2 lines of code.
        if (self::codeLines($hint) > self::MAX_CODE_LINES) {
            return null;
        }

        if (!is_string($category) || !in_array($category, self::CATEGORIES, true)) {
            $category = 'other';
        }

        return ['hint' => $hint, 'concept_to_review' => mb_substr($concept, 0, 120), 'mistake_category' => $category];
    }

    /** Lines that are inside a code block, or that end like a line of Java. */
    private static function codeLines(string $hint): int
    {
        $count = 0;
        $inFence = false;

        foreach (preg_split('/\R/', $hint) ?: [] as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inFence = !$inFence;
                continue;
            }
            $line = rtrim($line);
            if ($line === '') {
                continue;
            }
            if ($inFence || preg_match('/[;{}]$/', $line) === 1) {
                $count++;
            }
        }

        return $count;
    }
}