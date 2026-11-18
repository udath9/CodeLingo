<?php

declare(strict_types=1);

// Runs the REFERENCE solution of every published exercise against all its tests in the code checker.
// A good exercise passes every one of its own tests. Needs JUDGE0_URL and JUDGE0_TOKEN in backend/.env.
// Run from the repo root:   php backend\bin\validate-exercises.php

use CodeLingo\Repositories\ExerciseRepository;
use CodeLingo\Services\ExerciseGrader;
use CodeLingo\Services\ExerciseService;
use CodeLingo\Services\Judge\JudgeFactory;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\Config;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('UTC');
Config::load(dirname(__DIR__));

$judge = JudgeFactory::make();
$repo = new ExerciseRepository();
$anyFailed = false;

foreach ($repo->listForValidation() as $exercise) {
    $tests = $repo->tests((int) $exercise['id']);
    $stdins = array_map(static fn (array $t): string => ExerciseService::stdinFor($t['stdin']), $tests);

    try {
        $judged = $judge->runMany(
            (string) $exercise['reference_solution'],
            (int) $exercise['judge0_language_id'],
            $stdins,
            ExerciseService::limitsFor($exercise)
        );
        $graded = ExerciseGrader::grade($tests, $judged);
    } catch (JudgeUnavailableException $e) {
        fwrite(STDERR, 'The code checker is not available: ' . $e->getMessage() . "\n");
        exit(2);
    }

    echo ($graded['passed'] ? 'PASS  ' : 'FAIL  ') . $exercise['title']
        . ' (' . $graded['tests_passed'] . '/' . $graded['tests_total'] . ")\n";

    if (!$graded['passed']) {
        $anyFailed = true;
        foreach ($graded['results'] as $i => $result) {
            if ($result['status'] !== 'passed') {
                echo '      test ' . ($i + 1) . ': ' . $result['status'] . ' | expected '
                    . json_encode($result['expected_stdout']) . ' | got ' . json_encode($result['actual_stdout'])
                    . ($result['stderr'] !== '' ? ' | ' . json_encode($result['stderr']) : '') . "\n";
            }
        }
    }
}

exit($anyFailed ? 1 : 0);