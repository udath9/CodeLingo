<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/**
 * Validates and normalises a quiz question payload for all four question types.
 * Kept pure (no database calls) so it is easy to unit test.
 */
final class QuizQuestionValidator
{
    public const TYPES = ['mcq_single', 'mcq_multi', 'fill_blank', 'output_prediction'];

    /**
     * Validates $input and returns clean fields ready for SQL, or throws ApiException (422).
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function validate(array $input, bool $orderOptional = true): array
    {
        $v = new Validator($input);

        $type = $v->inList('type', self::TYPES, 'Question type');
        $promptMd = $v->text('prompt_md', 3, 2000, 'Question prompt');
        $explanationMd = $v->optionalText('explanation_md', 2000, 'Explanation');
        $points = array_key_exists('points', $input) && $input['points'] !== '' && $input['points'] !== null
            ? $v->intRange('points', 1, 100, 'Points')
            : 1;
        $orderNo = array_key_exists('order_no', $input) && $input['order_no'] !== '' && $input['order_no'] !== null
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : ($orderOptional ? null : $v->intRange('order_no', 1, 9999, 'Order number'));
        $caseSensitive = array_key_exists('case_sensitive', $input)
            ? $v->bool('case_sensitive', 'Case sensitive')
            : false;

        // Preserve indentation in code snippets (only normalise line endings and drop blank-only input).
        $codeSnippet = self::validateCodeSnippet($input, $v);

        $options = [];
        $acceptedAnswers = [];

        if ($type === 'mcq_single' || $type === 'mcq_multi') {
            $options = self::validateOptions($input, $type, $v);
            $caseSensitive = false;
        } elseif ($type === 'fill_blank' || $type === 'output_prediction') {
            $acceptedAnswers = self::validateAcceptedAnswers($input, $v);
            if ($type === 'output_prediction' && $codeSnippet === null) {
                $v->addError('code_snippet', 'Output prediction questions require a code snippet.');
            }
        }

        $v->throwIfFailed();

        return [
            'type'             => (string) $type,
            'prompt_md'        => (string) $promptMd,
            'code_snippet'     => $codeSnippet,
            'options'          => $options,
            'accepted_answers' => $acceptedAnswers,
            'case_sensitive'   => (bool) $caseSensitive,
            'explanation_md'   => $explanationMd,
            'points'           => (int) $points,
            'order_no'         => $orderNo,
        ];
    }

    private static function validateCodeSnippet(array $input, Validator $v): ?string
    {
        if (!array_key_exists('code_snippet', $input) || $input['code_snippet'] === null) {
            return null;
        }
        if (!is_string($input['code_snippet'])) {
            $v->addError('code_snippet', 'Code snippet must be text.');
            return null;
        }

        $snippet = str_replace(["\r\n", "\r"], "\n", $input['code_snippet']);
        if (trim($snippet) === '') {
            return null;
        }
        if (mb_strlen($snippet) > 5000) {
            $v->addError('code_snippet', 'Code snippet must be at most 5000 characters.');
            return null;
        }

        return trim($snippet, "\n");
    }

    /**
     * @return list<array{text: string, is_correct: bool}>
     */
    private static function validateOptions(array $input, string $type, Validator $v): array
    {
        $raw = $input['options'] ?? null;
        if (!is_array($raw) || count($raw) < 2) {
            $v->addError('options', 'Add at least 2 answer options.');
            return [];
        }
        if (count($raw) > 10) {
            $v->addError('options', 'A question can have at most 10 options.');
            return [];
        }

        $clean = [];
        $correctCount = 0;

        foreach ($raw as $option) {
            if (!is_array($option)) {
                $v->addError('options', 'Each option must be an object with text and is_correct.');
                return [];
            }
            $text = isset($option['text']) && is_string($option['text']) ? trim($option['text']) : '';
            if ($text === '' || mb_strlen($text) > 500) {
                $v->addError('options', 'Every option must have text between 1 and 500 characters.');
                return [];
            }
            $isCorrect = $option['is_correct'] ?? false;
            if (!is_bool($isCorrect)) {
                $v->addError('options', 'Each option must specify is_correct as true or false.');
                return [];
            }
            if ($isCorrect) {
                $correctCount++;
            }
            $clean[] = ['text' => $text, 'is_correct' => $isCorrect];
        }

        if ($type === 'mcq_single' && $correctCount !== 1) {
            $v->addError('options', 'Single-choice questions must have exactly 1 correct option.');
        }
        if ($type === 'mcq_multi' && $correctCount < 1) {
            $v->addError('options', 'Multiple-choice questions must have at least 1 correct option.');
        }

        return $clean;
    }

    /**
     * @return list<string>
     */
    private static function validateAcceptedAnswers(array $input, Validator $v): array
    {
        $raw = $input['accepted_answers'] ?? null;
        if (!is_array($raw)) {
            $v->addError('accepted_answers', 'Add at least 1 accepted answer.');
            return [];
        }

        $clean = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                $v->addError('accepted_answers', 'Accepted answers must be text.');
                return [];
            }
            $normalised = str_replace(["\r\n", "\r"], "\n", $item);
            if (trim($normalised) === '') {
                continue;
            }
            if (mb_strlen($normalised) > 500) {
                $v->addError('accepted_answers', 'Each accepted answer must be at most 500 characters.');
                return [];
            }
            $clean[] = trim($normalised);
        }

        if ($clean === []) {
            $v->addError('accepted_answers', 'Add at least 1 accepted answer.');
            return [];
        }
        if (count($clean) > 20) {
            $v->addError('accepted_answers', 'A question can have at most 20 accepted answers.');
            return [];
        }

        return array_values(array_unique($clean));
    }
}