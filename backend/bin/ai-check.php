<?php

declare(strict_types=1);

// Tries the AI from the command line: test keys, models and speed without running the whole app.
// Run from the repo root:
//   php backend\bin\ai-check.php models        lists the Gemini models your key may use
//   php backend\bin\ai-check.php               asks the AI exactly as the app would (backup included)
//   php backend\bin\ai-check.php gemini        asks only Gemini
//   php backend\bin\ai-check.php openrouter    asks only OpenRouter

use CodeLingo\Services\Ai\AiFactory;
use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\HintPrompt;
use CodeLingo\Services\Ai\HintValidator;
use CodeLingo\Support\Config;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('UTC');
Config::load(dirname(__DIR__));

$mode = strtolower($argv[1] ?? 'app');

if ($mode === 'models') {
    $key = trim((string) Config::get('GEMINI_API_KEY', ''));
    if ($key === '') {
        fwrite(STDERR, "GEMINI_API_KEY is not set in backend/.env\n");
        exit(1);
    }

    $http = new Client(['timeout' => 20, 'http_errors' => false]);
    $names = [];
    $pageToken = null;

    try {
        for ($page = 0; $page < 5; $page++) {
            $query = ['pageSize' => 200] + ($pageToken === null ? [] : ['pageToken' => $pageToken]);
            $response = $http->request('GET', 'https://generativelanguage.googleapis.com/v1beta/models', [
                'headers' => ['x-goog-api-key' => $key],
                'query'   => $query,
            ]);
            $data = json_decode((string) $response->getBody(), true);

            if ($response->getStatusCode() !== 200 || !is_array($data)) {
                fwrite(STDERR, 'Google answered HTTP ' . $response->getStatusCode() . ': ' . substr((string) $response->getBody(), 0, 300) . "\n");
                exit(1);
            }

            foreach ($data['models'] ?? [] as $model) {
                if (in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true)) {
                    $names[] = preg_replace('#^models/#', '', (string) $model['name']);
                }
            }

            $pageToken = $data['nextPageToken'] ?? null;
            if ($pageToken === null) {
                break;
            }
        }
    } catch (GuzzleException $e) {
        fwrite(STDERR, 'Cannot reach Google: ' . $e->getMessage() . "\n");
        exit(1);
    }

    sort($names);
    echo 'Models your key can use with generateContent (' . count($names) . "):\n";
    foreach ($names as $name) {
        echo "  $name\n";
    }
    echo "\nPut one of these names in AI_MODEL_FAST in backend/.env\n";
    exit(0);
}

$client = match ($mode) {
    'gemini'     => AiFactory::gemini(),
    'openrouter' => AiFactory::openRouter(),
    default      => AiFactory::make(),
};
if ($client === null || !$client->isConfigured()) {
    fwrite(STDERR, "That AI is not set up in backend/.env\n");
    exit(1);
}

// A realistic hint request: a learner who used next() instead of nextLine() in the Greeting exercise.
$problem = "### Task\nRead a name and print a friendly greeting.\n### Output\n`Hello, ` followed by the name and an exclamation mark.";
$code = "import java.util.Scanner;\npublic class Main {\n    public static void main(String[] args) {\n        Scanner in = new Scanner(System.in);\n        String name = in.next();\n        System.out.println(\"Hello \" + name);\n    }\n}";
$results = "Passed 0 of 3 tests.\nExample test 1: FAIL (wrong_answer)\n  input: Sam\n  expected output: Hello, Sam!\n  learner output: Hello Sam\nHidden tests failed: 1 of 1 (their inputs are secret).";

$thinking = strtolower(trim((string) Config::get('AI_THINKING', 'low')));
$thinking = in_array($thinking, ['low', 'medium', 'high'], true) ? $thinking : '';

echo 'Asking ' . $client->model() . " (thinking: " . ($thinking === '' ? 'off' : $thinking) . ") ...\n";
$started = microtime(true);

try {
    $out = $client->generate(HintPrompt::system(), HintPrompt::user($problem, $code, $results, 2), [
        'thinking'          => $thinking,
        'max_output_tokens' => 2048,
    ]);
} catch (AiUnavailableException $e) {
    printf("FAILED after %.1f seconds: %s\n", microtime(true) - $started, $e->getMessage());
    echo "(If the service sent details, they were printed just above this line.)\n";
    exit(1);
}

$seconds = microtime(true) - $started;
printf(
    "Answered by %s in %.1f seconds. Tokens: %d in, %d out (the output count includes any thinking).\n",
    $client->model(),
    $seconds,
    $out['input_tokens'],
    $out['output_tokens']
);

$parsed = HintValidator::parse($out['text']);
if ($parsed === null) {
    echo "The answer was NOT usable (our checks rejected it). Raw text:\n" . $out['text'] . "\n";
    exit(1);
}

echo "The answer is usable. The hint it wrote:\n  " . $parsed['hint'] . "\n";
echo '  Topic: ' . $parsed['concept_to_review'] . ' | category: ' . $parsed['mistake_category'] . "\n";