<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use RuntimeException;

/**
 * Turns a quiz Markdown file (see docs/content-format.md) into plain arrays.
 * It only parses and validates; it does not touch the database.
 */
final class QuizContentParser
{
    private const TYPES = [
        'single' => 'mcq_single',
        'multi'  => 'mcq_multi',
        'fill'   => 'fill_blank',
        'output' => 'output_prediction',
    ];

    /**
     * @return array{pass: int, title: ?string, questions: list<array<string,mixed>>}
     */
    public static function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $parts) !== 1) {
            throw new RuntimeException('The quiz file must start with a header between two --- lines (for example "pass: 70").');
        }

        $meta = [];
        foreach (explode("\n", $parts[1]) as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $pair) === 1) {
                $meta[$pair[1]] = trim($pair[2]);
            }
        }

        $pass = (int) ($meta['pass'] ?? 70);
        if ($pass < 1 || $pass > 100) {
            throw new RuntimeException('"pass" must be a number from 1 to 100.');
        }

        // Splits on lines like "## single". Result: [text before, type, body, type, body, ...]
        $chunks = preg_split('/^## (single|multi|fill|output)[ \t]*$/m', $parts[2], -1, PREG_SPLIT_DELIM_CAPTURE);
        $chunks = $chunks === false ? [] : $chunks;

        $questions = [];
        for ($i = 1; $i + 1 < count($chunks); $i += 2) {
            $questions[] = self::parseQuestion(self::TYPES[$chunks[$i]], $chunks[$i + 1], count($questions) + 1);
        }

        if ($questions === []) {
            throw new RuntimeException('The quiz has no questions. Start each question with a line like "## single".');
        }

        return ['pass' => $pass, 'title' => $meta['title'] ?? null, 'questions' => $questions];
    }

    /** @return array<string,mixed> */
    private static function parseQuestion(string $type, string $body, int $number): array
    {
        $promptLines = [];
        $snippet = null;
        $options = [];
        $answers = [];
        $explanation = null;
        $caseSensitive = false;
        $points = 1;

        $inFence = false;
        $fenceLines = [];
        $inExplanation = false;

        foreach (explode("\n", $body) as $line) {
            // The first fenced code block is the question's code snippet.
            if (str_starts_with(ltrim($line), '```')) {
                if (!$inFence) {
                    $inFence = true;
                    $fenceLines = [];
                } else {
                    $inFence = false;
                    $snippet ??= implode("\n", $fenceLines);
                }
                continue;
            }
            if ($inFence) {
                $fenceLines[] = $line;
                continue;
            }

            if (preg_match('/^- \[( |x|X)\]\s+(.+)$/', $line, $m) === 1) {
                $options[] = ['text' => trim($m[2]), 'correct' => strtolower($m[1]) === 'x'];
                $inExplanation = false;
            } elseif (preg_match('/^answer:\s*(.+)$/i', $line, $m) === 1) {
                $answers[] = str_replace('\n', "\n", trim($m[1]));
                $inExplanation = false;
            } elseif (preg_match('/^points:\s*(\d+)\s*$/i', $line, $m) === 1) {
                $points = max(1, (int) $m[1]);
            } elseif (preg_match('/^case:\s*(sensitive|insensitive)\s*$/i', $line, $m) === 1) {
                $caseSensitive = strtolower($m[1]) === 'sensitive';
            } elseif (preg_match('/^explanation:\s*(.*)$/i', $line, $m) === 1) {
                $explanation = trim($m[1]);
                $inExplanation = true;
            } elseif ($inExplanation) {
                $explanation .= "\n" . $line;
            } else {
                $promptLines[] = $line;
            }
        }

        if ($inFence) {
            throw new RuntimeException("Question $number: a code block is not closed (missing the closing ```).");
        }

        $prompt = trim(implode("\n", $promptLines));
        if ($prompt === '') {
            throw new RuntimeException("Question $number: the question text is empty.");
        }

        if ($type === 'mcq_single' || $type === 'mcq_multi') {
            if (count($options) < 2) {
                throw new RuntimeException("Question $number: needs at least 2 options (lines like \"- [ ] text\").");
            }
            $correct = count(array_filter($options, static fn (array $o): bool => $o['correct']));
            if ($type === 'mcq_single' && $correct !== 1) {
                throw new RuntimeException("Question $number: a \"single\" question needs exactly one [x] option (found $correct).");
            }
            if ($type === 'mcq_multi' && $correct < 1) {
                throw new RuntimeException("Question $number: a \"multi\" question needs at least one [x] option.");
            }
            if ($answers !== []) {
                throw new RuntimeException("Question $number: single and multi questions use options, not \"answer:\" lines.");
            }
        } else {
            if ($answers === []) {
                throw new RuntimeException("Question $number: needs at least one \"answer:\" line.");
            }
            if ($options !== []) {
                throw new RuntimeException("Question $number: fill and output questions use \"answer:\" lines, not options.");
            }
            if ($type === 'output_prediction' && $snippet === null) {
                throw new RuntimeException("Question $number: an \"output\" question needs a fenced code block to predict.");
            }
        }

        return [
            'type'             => $type,
            'prompt_md'        => $prompt,
            'code_snippet'     => $snippet,
            'options'          => $options,
            'accepted_answers' => $answers,
            'case_sensitive'   => $caseSensitive,
            'explanation_md'   => $explanation === null ? null : trim($explanation),
            'points'           => $points,
        ];
    }
}