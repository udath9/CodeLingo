<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/**
 * Language-agnostic execution and curriculum conventions keyed by programming_languages.slug.
 * Keeps AI prompts, starter templates and sandbox limits decoupled from any single language.
 */
final class LanguageProfileRegistry
{
    public const DIFFICULTY_LEVELS = ['beginner', 'intermediate', 'advanced'];

    private const ALIASES = [
        'java17'     => 'java',
        'java21'     => 'java',
        'py'         => 'python',
        'python3'    => 'python',
        'c++'        => 'cpp',
        'cxx'        => 'cpp',
        'js'         => 'javascript',
        'node'       => 'javascript',
        'nodejs'     => 'javascript',
    ];

    /**
     * Returns the profile for a language slug (falls back to a clean generic profile for any
     * newly added language in programming_languages).
     *
     * @return array{
     *     slug: string,
     *     display_name: string,
     *     code_fence: string,
     *     entry_rules: string,
     *     io_rules: string,
     *     starter_template: string,
     *     default_time_limit_ms: int,
     *     default_memory_limit_kb: int
     * }
     */
    public static function forSlug(string $slug, ?string $displayName = null): array
    {
        $normalised = self::normaliseSlug($slug);
        $profiles = self::profiles();

        if (isset($profiles[$normalised])) {
            $profile = $profiles[$normalised];
            if ($displayName !== null && trim($displayName) !== '') {
                $profile['display_name'] = trim($displayName);
            }
            return $profile;
        }

        $safeSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($slug))) ?: 'text';
        $label = ($displayName !== null && trim($displayName) !== '')
            ? trim($displayName)
            : ucfirst($safeSlug);

        return [
            'slug'                    => $safeSlug,
            'display_name'            => $label,
            'code_fence'              => $safeSlug,
            'entry_rules'             => "Write a single self-contained {$label} source file that compiles/runs directly in Judge0 without external libraries.",
            'io_rules'                => 'Read inputs from standard input (stdin) and print only the required answer to standard output (stdout) with no interactive prompts.',
            'starter_template'        => "// Write your {$label} solution here\n",
            'default_time_limit_ms'   => 5000,
            'default_memory_limit_kb' => 262144,
        ];
    }

    /** Returns pedagogy and difficulty guidance injected into composer prompts. */
    public static function difficultyGuidance(string $level): string
    {
        return match (strtolower(trim($level))) {
            'intermediate' => 'Target intermediate learners: explain trade-offs and common pitfalls, include multi-step quiz questions with plausible distractors, and design coding exercises with edge cases (empty/negative/boundary values) and clean structure.',
            'advanced'     => 'Target advanced learners: focus on edge-case correctness, algorithmic efficiency and subtle language semantics; write challenging quiz questions and thorough hidden boundary/tricky tests.',
            default        => 'Target beginner learners: use plain, encouraging language, short runnable code examples, approachable quiz questions, and one focused coding task with clear input/output examples.',
        };
    }

    public static function normaliseSlug(string $slug): string
    {
        $clean = strtolower(trim($slug));

        return self::ALIASES[$clean] ?? $clean;
    }

    /** @return array<string,array<string,mixed>> */
    private static function profiles(): array
    {
        return [
            'java' => [
                'slug'                    => 'java',
                'display_name'            => 'Java',
                'code_fence'              => 'java',
                'entry_rules'             => 'Use a single public class named Main with `public static void main(String[] args)` and no `package` declaration.',
                'io_rules'                => 'Read stdin with `java.util.Scanner(System.in)` (or `BufferedReader`) and print results with `System.out.println`. Never print interactive prompts like "Enter a number:".',
                'starter_template'        => "import java.util.Scanner;\n\npublic class Main {\n    public static void main(String[] args) {\n        Scanner in = new Scanner(System.in);\n        // Write your solution here\n    }\n}",
                'default_time_limit_ms'   => 5000,
                'default_memory_limit_kb' => 262144,
            ],
            'python' => [
                'slug'                    => 'python',
                'display_name'            => 'Python',
                'code_fence'              => 'python',
                'entry_rules'             => 'Write standard Python 3 code runnable as a single script using only the standard library.',
                'io_rules'                => 'Read stdin with `input()` or `sys.stdin.read()` (never pass a prompt string to `input()`) and output with `print()`.',
                'starter_template'        => "import sys\n\ndef main():\n    # Write your solution here\n    pass\n\nif __name__ == \"__main__\":\n    main()",
                'default_time_limit_ms'   => 5000,
                'default_memory_limit_kb' => 131072,
            ],
            'cpp' => [
                'slug'                    => 'cpp',
                'display_name'            => 'C++',
                'code_fence'              => 'cpp',
                'entry_rules'             => 'Write standard C++17 code with `int main()` returning 0 and standard headers only (e.g. `<iostream>`, `<string>`, `<vector>`).',
                'io_rules'                => 'Read stdin with `std::cin` or `std::getline` and write stdout with `std::cout`. Never print interactive prompts.',
                'starter_template'        => "#include <iostream>\nusing namespace std;\n\nint main() {\n    // Write your solution here\n    return 0;\n}",
                'default_time_limit_ms'   => 5000,
                'default_memory_limit_kb' => 262144,
            ],
            'javascript' => [
                'slug'                    => 'javascript',
                'display_name'            => 'JavaScript',
                'code_fence'              => 'javascript',
                'entry_rules'             => 'Write standard Node.js JavaScript using built-in modules only (`fs`).',
                'io_rules'                => 'Read all stdin via `const input = require("fs").readFileSync(0, "utf8");` and print answers with `console.log()`. Never print interactive prompts.',
                'starter_template'        => "const fs = require('fs');\nconst input = fs.readFileSync(0, 'utf8').trim();\n\n// Write your solution here\n",
                'default_time_limit_ms'   => 5000,
                'default_memory_limit_kb' => 262144,
            ],
        ];
    }
}