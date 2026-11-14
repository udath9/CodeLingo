<?php

declare(strict_types=1);

// Imports lesson and quiz Markdown files into the database.
// Run from the repo root:   php backend\bin\import-content.php
// Safe to run again: lessons are updated and each quiz is rebuilt from its file.

use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Repositories\PathRepository;
use CodeLingo\Repositories\QuizRepository;
use CodeLingo\Support\Config;
use CodeLingo\Support\QuizContentParser;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('UTC');
Config::load(dirname(__DIR__));

/**
 * Splits a lesson file into its header values and its Markdown body.
 * The header sits between two "---" lines and has lines like  title: Loops
 *
 * @return array{0: array<string,string>, 1: string}
 */
function parseLesson(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);

    if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $parts) !== 1) {
        throw new RuntimeException('The file must start with a header between two --- lines.');
    }

    $meta = [];
    foreach (explode("\n", $parts[1]) as $line) {
        if (preg_match('/^(\w+):\s*(.*)$/', $line, $pair) === 1) {
            $meta[$pair[1]] = trim($pair[2]);
        }
    }

    return [$meta, trim($parts[2])];
}

const PATH_TITLE = 'Java Beginner';
$contentDir = dirname(__DIR__, 2) . '/database/content/java-beginner';

$path = (new PathRepository())->findIdAndOwnerByTitle(PATH_TITLE);
if ($path === null) {
    fwrite(STDERR, 'Learning path "' . PATH_TITLE . "\" not found. Did you load database/seed.sql?\n");
    exit(1);
}

$files = glob($contentDir . '/*.md') ?: [];
sort($files);
if ($files === []) {
    fwrite(STDERR, "No .md files found in $contentDir\n");
    exit(1);
}

$lessons = new LessonRepository();
$quizzes = new QuizRepository();
$hadErrors = false;

foreach ($files as $file) {
    $name = basename($file);

    if (str_ends_with($name, '.quiz.md')) {
        continue; // quizzes are imported together with their lesson, below
    }

    // "03-operators.md" -> lesson number 3
    if (preg_match('/^(\d+)-/', $name, $number) !== 1) {
        echo "Skipping $name (the file name must start with a number, like 01-hello.md)\n";
        continue;
    }

    try {
        [$meta, $body] = parseLesson((string) file_get_contents($file));
        if (($meta['title'] ?? '') === '') {
            echo "Skipping $name (no title in the header)\n";
            continue;
        }

        $result = $lessons->upsertFromContent(
            (int) $path['id'],
            (int) $number[1],
            $meta['title'],
            $body,
            (int) ($meta['xp'] ?? 10),
            (int) $path['created_by']
        );
        echo str_pad($result['action'], 8) . ' lesson ' . (int) $number[1] . ': ' . $meta['title'] . "\n";

        $quizFile = substr($file, 0, -3) . '.quiz.md';
        if (is_file($quizFile)) {
            $quiz = QuizContentParser::parse((string) file_get_contents($quizFile));
            $quizzes->replaceQuiz(
                $result['id'],
                $quiz['title'] ?? ($meta['title'] . ' quiz'),
                $quiz['pass'],
                $quiz['questions']
            );
            echo '         quiz: ' . count($quiz['questions']) . ' questions, pass mark ' . $quiz['pass'] . "%\n";
        }
    } catch (RuntimeException $e) {
        fwrite(STDERR, "ERROR in $name: " . $e->getMessage() . "\n");
        $hadErrors = true;
    }
}

exit($hadErrors ? 1 : 0);