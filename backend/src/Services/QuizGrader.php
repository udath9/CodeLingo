<?php

declare(strict_types=1);

namespace CodeLingo\Services;

/**
 * Grades quiz answers. No database here, so it is easy to test.
 *
 * A question is an array with: id, type, points, case_sensitive, accepted_answers (list of strings)
 * and options (list of ['id' => int, 'is_correct' => bool]).
 */
final class QuizGrader
{
    private const MAX_TEXT_LENGTH = 500;

    /** Trims, unifies line endings, ignores spaces at line ends, and lower-cases unless case sensitive. */
    public static function normalizeText(string $text, bool $caseSensitive): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map('rtrim', explode("\n", $text));
        $text = trim(implode("\n", $lines));

        return $caseSensitive ? $text : mb_strtolower($text);
    }

    /** @param array<string,mixed> $question */
    public static function isCorrect(array $question, mixed $answer): bool
    {
        return match ($question['type']) {
            'mcq_single'                      => self::singleCorrect($question, $answer),
            'mcq_multi'                       => self::multiCorrect($question, $answer),
            'fill_blank', 'output_prediction' => self::textCorrect($question, $answer),
            default                           => false,
        };
    }

    /**
     * Grades a whole quiz. $answers maps question id => answer. Unanswered questions score 0.
     *
     * @param list<array<string,mixed>> $questions
     * @param array<int|string,mixed>   $answers
     * @return array<string,mixed>
     */
    public static function grade(array $questions, array $answers, int $passPercent): array
    {
        $score = 0;
        $total = 0;
        $results = [];

        foreach ($questions as $question) {
            $id = (int) $question['id'];
            $points = (int) $question['points'];
            $total += $points;

            $answer = $answers[$id] ?? null;
            $correct = self::isCorrect($question, $answer);
            if ($correct) {
                $score += $points;
            }

            $results[] = [
                'question_id'    => $id,
                'is_correct'     => $correct,
                'points_awarded' => $correct ? $points : 0,
                'answer'         => self::storableAnswer($answer),
            ];
        }

        return [
            'score'   => $score,
            'total'   => $total,
            'percent' => $total > 0 ? round($score * 100 / $total, 2) : 0.0,
            // Whole-number maths, so exactly 70% passes a 70% mark.
            'passed'  => $total > 0 && $score * 100 >= $passPercent * $total,
            'perfect' => $total > 0 && $score === $total,
            'results' => $results,
        ];
    }

    private static function singleCorrect(array $question, mixed $answer): bool
    {
        $id = self::toOptionId($answer);
        if ($id === null) {
            return false;
        }

        foreach ($question['options'] as $option) {
            if ((int) $option['id'] === $id) {
                return (bool) $option['is_correct'];
            }
        }

        return false;
    }

    /** All-or-nothing: the chosen set must equal the correct set. */
    private static function multiCorrect(array $question, mixed $answer): bool
    {
        if (!is_array($answer)) {
            return false;
        }

        $chosen = [];
        foreach ($answer as $item) {
            $id = self::toOptionId($item);
            if ($id === null) {
                return false;
            }
            $chosen[$id] = true;
        }

        $correct = [];
        foreach ($question['options'] as $option) {
            if ((bool) $option['is_correct']) {
                $correct[(int) $option['id']] = true;
            }
        }

        $chosenIds = array_keys($chosen);
        $correctIds = array_keys($correct);
        sort($chosenIds);
        sort($correctIds);

        return $chosenIds === $correctIds;
    }

    private static function textCorrect(array $question, mixed $answer): bool
    {
        if (!is_string($answer) || strlen($answer) > self::MAX_TEXT_LENGTH) {
            return false;
        }

        $caseSensitive = (int) ($question['case_sensitive'] ?? 0) === 1;
        $given = self::normalizeText($answer, $caseSensitive);
        if ($given === '') {
            return false;
        }

        foreach ((array) ($question['accepted_answers'] ?? []) as $accepted) {
            if (is_string($accepted) && self::normalizeText($accepted, $caseSensitive) === $given) {
                return true;
            }
        }

        return false;
    }

    private static function toOptionId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && strlen($value) < 18) {
            return (int) $value;
        }

        return null;
    }

    /** What we keep in quiz_attempt_answers: only small, safe values. */
    private static function storableAnswer(mixed $answer): mixed
    {
        if (is_int($answer)) {
            return $answer;
        }
        if (is_string($answer)) {
            return mb_substr($answer, 0, self::MAX_TEXT_LENGTH);
        }
        if (is_array($answer)) {
            $ids = [];
            foreach (array_slice($answer, 0, 20) as $item) {
                $id = self::toOptionId($item);
                if ($id !== null) {
                    $ids[] = $id;
                }
            }

            return $ids;
        }

        return null;
    }
}