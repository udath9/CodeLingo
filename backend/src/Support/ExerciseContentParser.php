<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use RuntimeException;

/**
 * Turns an exercise Markdown file (see docs/content-format.md) into plain arrays.
 * It only parses and validates; it does not touch the database.
 */
final class ExerciseContentParser
{
    private const DIFFICULTIES = ['easy', 'medium', 'hard'];
    private const CATEGORIES = ['typical', 'boundary', 'edge', 'tricky'];
    private const COMPARE_MODES = ['exact', 'trim', 'tokens', 'float_tol'];
    private const MIN_TESTS = 5;   // spec section 14: at least 5 tests ...
    private const MIN_HIDDEN = 2;  // ... and at least 2 hidden ones

    /**
     * @return array{title: string, xp: int, difficulty: string, time_limit_ms: int, instructions_md: string,
     *               starter_code: string, reference_solution: string, constraints: ?array<string,list<string>>,
     *               tests: list<array<string,mixed>>}
     */
    public static function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $parts) !== 1) {
            throw new RuntimeException('The exercise file must start with a header between two --- lines.');
        }

        $meta = [];
        foreach (explode("\n", $parts[1]) as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $pair) === 1) {
                $meta[$pair[1]] = trim($pair[2]);
            }
        }

        $title = $meta['title'] ?? '';
        if ($title === '') {
            throw new RuntimeException('The header needs a "title:" line.');
        }

        $difficulty = $meta['difficulty'] ?? 'easy';
        if (!in_array($difficulty, self::DIFFICULTIES, true)) {
            throw new RuntimeException('"difficulty" must be easy, medium or hard.');
        }

        $xp = (int) ($meta['xp'] ?? 25);
        if ($xp < 1 || $xp > 500) {
            throw new RuntimeException('"xp" must be a number from 1 to 500.');
        }

        $timeLimit = (int) ($meta['time_limit_ms'] ?? 5000);
        if ($timeLimit < 500 || $timeLimit > 15000) {
            throw new RuntimeException('"time_limit_ms" must be from 500 to 15000.');
        }

        $mustUse = self::listValue($meta['must_use'] ?? '');
        $mustNotUse = self::listValue($meta['must_not_use'] ?? '');
        $constraints = $mustUse === [] && $mustNotUse === [] ? null : ['must_use' => $mustUse, 'must_not_use' => $mustNotUse];

        // Splits on lines like "## starter", "## reference" and "## test visible boundary".
        $chunks = preg_split('/^## (starter|reference|test(?:[ \t][^\n]*)?)[ \t]*$/m', $parts[2], -1, PREG_SPLIT_DELIM_CAPTURE);
        $chunks = $chunks === false ? [''] : $chunks;

        $instructions = trim($chunks[0]);
        if ($instructions === '') {
            throw new RuntimeException('The instructions (the text before "## starter") are empty.');
        }

        $starter = null;
        $reference = null;
        $tests = [];

        for ($i = 1; $i + 1 < count($chunks); $i += 2) {
            $label = trim($chunks[$i]);
            $body = $chunks[$i + 1];

            if ($label === 'starter') {
                $starter = self::firstBlock($body, 'starter');
            } elseif ($label === 'reference') {
                $reference = self::firstBlock($body, 'reference');
            } else {
                $tests[] = self::parseTest($label, $body, count($tests) + 1);
            }
        }

        if ($starter === null) {
            throw new RuntimeException('Missing a "## starter" section with a code block.');
        }
        if ($reference === null) {
            throw new RuntimeException('Missing a "## reference" section with a code block.');
        }

        $hidden = count(array_filter($tests, static fn (array $t): bool => !$t['visible']));
        if (count($tests) < self::MIN_TESTS) {
            throw new RuntimeException('Needs at least ' . self::MIN_TESTS . ' tests (found ' . count($tests) . ').');
        }
        if ($hidden < self::MIN_HIDDEN) {
            throw new RuntimeException('Needs at least ' . self::MIN_HIDDEN . ' hidden tests (found ' . $hidden . ').');
        }
        if (count($tests) - $hidden < 1) {
            throw new RuntimeException('Needs at least one visible test, so learners can see an example.');
        }

        return [
            'title'              => $title,
            'xp'                 => $xp,
            'difficulty'         => $difficulty,
            'time_limit_ms'      => $timeLimit,
            'instructions_md'    => $instructions,
            'starter_code'       => $starter,
            'reference_solution' => $reference,
            'constraints'        => $constraints,
            'tests'              => $tests,
        ];
    }

    /** @return array<string,mixed> */
    private static function parseTest(string $label, string $body, int $number): array
    {
        $words = preg_split('/[ \t]+/', $label) ?: [];

        $visibility = $words[1] ?? '';
        if (!in_array($visibility, ['visible', 'hidden'], true)) {
            throw new RuntimeException("Test $number: write \"## test visible\" or \"## test hidden\".");
        }
        $visible = $visibility === 'visible';

        $category = $words[2] ?? ($visible ? null : 'typical');
        if ($category !== null && !in_array($category, self::CATEGORIES, true)) {
            throw new RuntimeException("Test $number: the category must be typical, boundary, edge or tricky.");
        }

        $compare = 'trim';
        if (preg_match('/^compare:\s*(\w+)\s*$/m', $body, $m) === 1) {
            $compare = $m[1];
            if (!in_array($compare, self::COMPARE_MODES, true)) {
                throw new RuntimeException("Test $number: \"compare\" must be exact, trim, tokens or float_tol.");
            }
        }

        $stdin = null;
        $expected = null;
        foreach (self::blocks($body) as $block) {
            if ($block['tag'] === 'stdin') {
                $stdin ??= $block['code'];
            } elseif ($block['tag'] === 'expected') {
                $expected ??= $block['code'];
            }
        }

        if ($stdin === null) {
            throw new RuntimeException("Test $number: needs a ```stdin block (leave it empty if the program reads nothing).");
        }
        if ($expected === null || trim($expected) === '') {
            throw new RuntimeException("Test $number: needs a non-empty ```expected block.");
        }

        return [
            'visible'  => $visible,
            'category' => $category,
            'stdin'    => $stdin,
            'expected' => $expected,
            'compare'  => $compare,
        ];
    }

    /** The code of the first fenced block in a section. */
    private static function firstBlock(string $body, string $section): string
    {
        $blocks = self::blocks($body);
        if ($blocks === []) {
            throw new RuntimeException("The \"## $section\" section needs a fenced code block.");
        }

        return $blocks[0]['code'];
    }

    /** @return list<array{tag: string, code: string}> */
    private static function blocks(string $body): array
    {
        preg_match_all('/^```([A-Za-z0-9_-]*)[ \t]*\n(.*?)^```[ \t]*$/ms', $body, $matches, PREG_SET_ORDER);

        $blocks = [];
        foreach ($matches as $match) {
            $blocks[] = ['tag' => $match[1], 'code' => rtrim($match[2], "\n")];
        }

        return $blocks;
    }

    /** @return list<string> */
    private static function listValue(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== ''));
    }
}