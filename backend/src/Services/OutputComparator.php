<?php

declare(strict_types=1);

namespace CodeLingo\Services;

/** Decides whether a program's output matches the expected output (spec section 7.4, step 4). */
final class OutputComparator
{
    private const TOLERANCE = 0.000001;

    /**
     * Modes: exact (byte for byte), trim (the default), tokens (whitespace is ignored),
     * float_tol (like tokens, and numbers may differ by a tiny amount).
     */
    public static function matches(string $expected, string $actual, string $mode): bool
    {
        return match ($mode) {
            'exact'     => $expected === $actual,
            'tokens'    => self::tokens($expected) === self::tokens($actual),
            'float_tol' => self::floatTolerant($expected, $actual),
            default     => self::normalize($expected) === self::normalize($actual),
        };
    }

    /** Unifies line endings, ignores spaces at line ends and blank lines at the very end. */
    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map('rtrim', explode("\n", $text));

        return rtrim(implode("\n", $lines), "\n");
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        $parts = preg_split('/\s+/', trim($text));

        return $parts === false || $parts === [''] ? [] : $parts;
    }

    private static function floatTolerant(string $expected, string $actual): bool
    {
        $a = self::tokens($expected);
        $b = self::tokens($actual);

        if (count($a) !== count($b)) {
            return false;
        }

        foreach ($a as $i => $token) {
            if ($token === $b[$i]) {
                continue;
            }
            if (!is_numeric($token) || !is_numeric($b[$i])) {
                return false;
            }

            $x = (float) $token;
            $y = (float) $b[$i];
            if (abs($x - $y) > self::TOLERANCE * max(1.0, abs($x))) {
                return false;
            }
        }

        return true;
    }
}