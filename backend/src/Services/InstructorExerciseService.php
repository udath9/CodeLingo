<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\InstructorExerciseRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Services\Judge\JudgeFactory;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\ExerciseFormValidator;

/**
 * Business rules for instructors (and admins) creating, validating and publishing coding exercises.
 *
 * Security rules:
 * - Only instructors/admins can call these methods (enforced by route middleware).
 * - Instructors can edit only content they own; admins can edit everything.
 * - Reference solutions run ONLY in the sandbox via JudgeClientInterface, never on the web server.
 * - Publishing is blocked unless a reference solution exists, >= 3 tests are approved, and
 *   the reference solution passes every approved test in the sandbox.
 */
final class InstructorExerciseService
{
    public function __construct(
        private LessonRepository $lessons = new LessonRepository(),
        private InstructorExerciseRepository $exercises = new InstructorExerciseRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository(),
        private ?JudgeClientInterface $judge = null
    ) {
    }

    /** Lists all exercises for a lesson plus active languages for the create form. */
    public function listLessonExercises(int $lessonId, array $actor): array
    {
        $lesson = $this->lessons->findByIdForInstructor($lessonId);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        $exercises = array_map(
            fn (array $row): array => $this->formatSummary($row, $actor),
            $this->exercises->listByLesson($lessonId)
        );

        $languages = array_map(
            static fn (array $lang): array => [
                'id'                 => (int) $lang['id'],
                'name'               => $lang['name'],
                'slug'               => $lang['slug'],
                'judge0_language_id' => (int) $lang['judge0_language_id'],
            ],
            $this->exercises->listActiveLanguages()
        );

        return [
            'lesson' => [
                'id'          => (int) $lesson['id'],
                'path_id'     => (int) $lesson['path_id'],
                'title'       => $lesson['title'],
                'author_name' => $lesson['author_name'],
                'can_edit'    => $this->canEdit($actor, (int) $lesson['created_by']),
            ],
            'exercises' => $exercises,
            'languages' => $languages,
        ];
    }

    /** Full exercise details including reference_solution, all test cases and publish checklist. */
    public function getExercise(int $exerciseId, array $actor): array
    {
        $row = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($row === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }

        $tests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));
        $languages = array_map(
            static fn (array $lang): array => [
                'id'                 => (int) $lang['id'],
                'name'               => $lang['name'],
                'slug'               => $lang['slug'],
                'judge0_language_id' => (int) $lang['judge0_language_id'],
            ],
            $this->exercises->listActiveLanguages()
        );

        return [
            'exercise'  => $this->formatFull($row, $actor),
            'tests'     => $tests,
            'checklist' => ExerciseFormValidator::buildChecklist($row['reference_solution'], $tests),
            'languages' => $languages,
        ];
    }

    public function createExercise(array $actor, array $input): array
    {
        $data = ExerciseFormValidator::validateExercise($input, true);

        $lesson = $this->lessons->findByIdForInstructor((int) $data['lesson_id']);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $lesson['created_by']);

        $data['language_id'] = $this->resolveLanguageId($data['language_id']);
        $exerciseId = $this->exercises->createExercise($data, (int) $actor['id']);

        $this->activity->log(
            (int) $actor['id'],
            'created',
            'exercise',
            $exerciseId,
            $data['title'],
            'In lesson: ' . $lesson['title'] . ' (draft)'
        );

        return $this->getExercise($exerciseId, $actor);
    }

    public function updateExercise(int $exerciseId, array $actor, array $input): array
    {
        $existing = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        // Merge with existing values so partial PUT requests work cleanly.
        $merged = array_merge([
            'title'              => $existing['title'],
            'instructions_md'    => $existing['instructions_md'],
            'starter_code'       => $existing['starter_code'],
            'reference_solution' => $existing['reference_solution'],
            'language_id'        => (int) $existing['language_id'],
            'difficulty'         => $existing['difficulty'],
            'xp_reward'          => (int) $existing['xp_reward'],
            'time_limit_ms'      => (int) $existing['time_limit_ms'],
            'memory_limit_kb'    => (int) $existing['memory_limit_kb'],
        ], $input);

        $data = ExerciseFormValidator::validateExercise($merged, false);
        $data['language_id'] = $this->resolveLanguageId($data['language_id']);

        $this->exercises->updateExercise($exerciseId, $data);
        $this->activity->log(
            (int) $actor['id'],
            'updated',
            'exercise',
            $exerciseId,
            $data['title']
        );

        return $this->getExercise($exerciseId, $actor);
    }

    public function deleteExercise(int $exerciseId, array $actor): void
    {
        $existing = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $this->exercises->deleteExercise($exerciseId);
        $this->activity->log(
            (int) $actor['id'],
            'deleted',
            'exercise',
            $exerciseId,
            (string) $existing['title']
        );
    }

    public function createTest(int $exerciseId, array $actor, array $input): array
    {
        $exercise = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $exercise['created_by']);

        $data = ExerciseFormValidator::validateTestCase($input);
        $orderNo = $data['order_no'] ?? $this->exercises->nextTestOrderNo($exerciseId);

        $testId = $this->exercises->createTest($exerciseId, $data, $orderNo, 'manual');
        $this->activity->log(
            (int) $actor['id'],
            'created',
            'test_case',
            $testId,
            $exercise['title'],
            ($data['is_hidden'] ? 'Hidden' : 'Visible') . ' test (' . $data['status'] . ')'
        );

        $tests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));
        $created = $this->findFormattedTest($tests, $testId);

        return [
            'test'      => $created,
            'tests'     => $tests,
            'checklist' => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $tests),
        ];
    }

    public function updateTest(int $testId, array $actor, array $input): array
    {
        $existing = $this->exercises->findTestWithOwner($testId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Test case not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $merged = array_merge([
            'stdin'           => $existing['stdin'],
            'expected_stdout' => $existing['expected_stdout'],
            'is_hidden'       => (int) $existing['is_hidden'] === 1,
            'weight'          => (int) $existing['weight'],
            'compare_mode'    => $existing['compare_mode'],
            'category'        => $existing['category'],
            'status'          => $existing['status'],
            'order_no'        => (int) $existing['order_no'],
        ], $input);

        $data = ExerciseFormValidator::validateTestCase($merged);
        $exerciseId = (int) $existing['exercise_id'];

        $demotingApproved = $existing['status'] === 'approved' && $data['status'] !== 'approved';
        if ((int) $existing['is_published'] === 1 && $demotingApproved) {
            if ($this->exercises->countApprovedTests($exerciseId) <= ExerciseFormValidator::MIN_APPROVED_TO_PUBLISH) {
                throw new ApiException(
                    'min_approved_tests',
                    'A published exercise must keep at least 3 approved tests. Unpublish it first or approve another test.',
                    409
                );
            }
        }

        $orderNo = $data['order_no'] ?? (int) $existing['order_no'];
        $this->exercises->updateTest($testId, $data, $orderNo);

        $this->activity->log(
            (int) $actor['id'],
            'updated',
            'test_case',
            $testId,
            (string) $existing['exercise_title'],
            ($data['is_hidden'] ? 'Hidden' : 'Visible') . ' test (' . $data['status'] . ')'
        );

        $exercise = (array) $this->exercises->findWithOwnerAndLanguage($exerciseId);
        $tests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));

        return [
            'test'      => $this->findFormattedTest($tests, $testId),
            'tests'     => $tests,
            'checklist' => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $tests),
        ];
    }

    public function deleteTest(int $testId, array $actor): array
    {
        $existing = $this->exercises->findTestWithOwner($testId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Test case not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $exerciseId = (int) $existing['exercise_id'];
        if ((int) $existing['is_published'] === 1 && $existing['status'] === 'approved') {
            if ($this->exercises->countApprovedTests($exerciseId) <= ExerciseFormValidator::MIN_APPROVED_TO_PUBLISH) {
                throw new ApiException(
                    'min_approved_tests',
                    'A published exercise must keep at least 3 approved tests. Unpublish it first or add another approved test.',
                    409
                );
            }
        }

        $this->exercises->deleteTest($testId);
        $this->activity->log(
            (int) $actor['id'],
            'deleted',
            'test_case',
            $testId,
            (string) $existing['exercise_title']
        );

        $exercise = (array) $this->exercises->findWithOwnerAndLanguage($exerciseId);
        $tests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));

        return [
            'deleted'   => true,
            'id'        => $testId,
            'tests'     => $tests,
            'checklist' => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $tests),
        ];
    }

    /**
     * Runs the saved reference_solution against all tests (or only approved tests) in Judge0.
     * Instructors receive full stdout/stderr/stdin even for hidden tests.
     */
    public function validateReference(int $exerciseId, array $actor, array $input = []): array
    {
        $exercise = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $exercise['created_by']);

        $reference = trim((string) ($exercise['reference_solution'] ?? ''));
        if ($reference === '') {
            throw new ApiException(
                'missing_reference',
                'Save a reference solution before running validation.',
                422,
                ['reference_solution' => 'Reference solution is required.']
            );
        }

        $scope = ($input['scope'] ?? 'all') === 'approved' ? 'approved' : 'all';
        $allTests = $this->exercises->listTests($exerciseId);
        $testsToRun = $scope === 'approved'
            ? array_values(array_filter($allTests, static fn (array $t): bool => $t['status'] === 'approved'))
            : $allTests;

        if ($testsToRun === []) {
            throw new ApiException(
                'no_tests',
                $scope === 'approved'
                    ? 'There are no approved tests to run yet.'
                    : 'Add at least one test case before validating the reference solution.',
                409
            );
        }

        $validation = $this->runAgainstJudge($exercise, $testsToRun);

        return [
            'scope'      => $scope,
            'validation' => $validation,
            'checklist'  => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $allTests),
        ];
    }

    /**
     * Publishes an exercise only if:
     * 1. It has a non-empty reference_solution.
     * 2. It has at least 3 approved tests.
     * 3. The reference solution passes every approved test in Judge0.
     */
    public function publishExercise(int $exerciseId, array $actor): array
    {
        $exercise = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $exercise['created_by']);

        $reference = trim((string) ($exercise['reference_solution'] ?? ''));
        if ($reference === '') {
            throw new ApiException(
                'missing_reference',
                'Add and save a reference solution before publishing.',
                409
            );
        }

        $allTests = $this->exercises->listTests($exerciseId);
        $approvedTests = array_values(array_filter(
            $allTests,
            static fn (array $t): bool => $t['status'] === 'approved'
        ));

        if (count($approvedTests) < ExerciseFormValidator::MIN_APPROVED_TO_PUBLISH) {
            throw new ApiException(
                'min_approved_tests',
                'Approve at least 3 test cases before publishing (currently ' . count($approvedTests) . ').',
                409
            );
        }

        $validation = $this->runAgainstJudge($exercise, $approvedTests);
        if (!$validation['passed']) {
            // Return ok:true with published:false so the frontend client receives the full mismatch details.
            return [
                'published'  => false,
                'message'    => 'Publishing blocked: the reference solution failed '
                    . ($validation['tests_total'] - $validation['tests_passed'])
                    . ' of ' . $validation['tests_total'] . ' approved test(s).',
                'validation' => $validation,
                'exercise'   => $this->formatFull($exercise, $actor),
                'checklist'  => ExerciseFormValidator::buildChecklist($exercise['reference_solution'], $allTests),
            ];
        }

        $this->exercises->setPublished($exerciseId, true);
        $this->activity->log(
            (int) $actor['id'],
            'published',
            'exercise',
            $exerciseId,
            (string) $exercise['title'],
            'Verified against ' . count($approvedTests) . ' approved tests'
        );

        $updated = (array) $this->exercises->findWithOwnerAndLanguage($exerciseId);

        return [
            'published'  => true,
            'message'    => 'Exercise validated and published. Learners can now solve it.',
            'validation' => $validation,
            'exercise'   => $this->formatFull($updated, $actor),
            'checklist'  => ExerciseFormValidator::buildChecklist($updated['reference_solution'], $allTests),
        ];
    }

    public function unpublishExercise(int $exerciseId, array $actor): array
    {
        $exercise = $this->exercises->findWithOwnerAndLanguage($exerciseId);
        if ($exercise === null) {
            throw new ApiException('not_found', 'Coding exercise not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $exercise['created_by']);

        $this->exercises->setPublished($exerciseId, false);
        $this->activity->log(
            (int) $actor['id'],
            'unpublished',
            'exercise',
            $exerciseId,
            (string) $exercise['title']
        );

        $updated = (array) $this->exercises->findWithOwnerAndLanguage($exerciseId);
        $tests = array_map([self::class, 'formatTest'], $this->exercises->listTests($exerciseId));

        return [
            'published' => false,
            'exercise'  => $this->formatFull($updated, $actor),
            'checklist' => ExerciseFormValidator::buildChecklist($updated['reference_solution'], $tests),
        ];
    }

    /**
     * Executes $exercise['reference_solution'] against $tests in Judge0 and enriches results.
     *
     * @param list<array<string,mixed>> $tests
     * @return array<string,mixed>
     */
    private function runAgainstJudge(array $exercise, array $tests): array
    {
        $timeLimitMs = max(500, (int) $exercise['time_limit_ms']);
        $limits = [
            'cpu_time_limit'  => round($timeLimitMs / 1000, 2),
            'wall_time_limit' => round(min(20000, max(5000, $timeLimitMs * 2)) / 1000, 2),
            'memory_limit'    => (int) $exercise['memory_limit_kb'],
        ];

        $stdins = array_map(static fn (array $t): string => (string) $t['stdin'], $tests);
        $judge = $this->judge ??= JudgeFactory::make();

        try {
            $judged = $judge->runMany(
                (string) $exercise['reference_solution'],
                (int) $exercise['judge0_language_id'],
                $stdins,
                $limits
            );
            $graded = ExerciseGrader::grade($tests, $judged);
        } catch (JudgeUnavailableException $e) {
            throw new ApiException(
                'judge_unavailable',
                'The code runner is not available right now: ' . $e->getMessage(),
                503
            );
        }

        $metaById = [];
        foreach ($tests as $test) {
            $metaById[(int) $test['id']] = [
                'order_no'        => (int) $test['order_no'],
                'approval_status' => (string) $test['status'],
                'source'          => (string) $test['source'],
            ];
        }

        $approvedTotal = 0;
        $approvedPassed = 0;
        $enrichedResults = [];

        foreach ($graded['results'] as $result) {
            $meta = $metaById[$result['test_id']] ?? ['order_no' => 0, 'approval_status' => 'draft', 'source' => 'manual'];
            if ($meta['approval_status'] === 'approved') {
                $approvedTotal++;
                if ($result['status'] === 'passed') {
                    $approvedPassed++;
                }
            }
            $enrichedResults[] = array_merge($result, $meta);
        }

        return [
            'passed'              => $graded['passed'],
            'tests_passed'        => $graded['tests_passed'],
            'tests_total'         => $graded['tests_total'],
            'approved_passed'     => $approvedPassed,
            'approved_total'      => $approvedTotal,
            'all_approved_passed' => $approvedTotal > 0 && $approvedPassed === $approvedTotal,
            'compile_output'      => $graded['compile_output'],
            'results'             => $enrichedResults,
        ];
    }

    private function resolveLanguageId(?int $requestedId): int
    {
        if ($requestedId !== null) {
            if (!$this->exercises->languageExists($requestedId)) {
                throw new ApiException(
                    'validation_failed',
                    'Please fix the highlighted fields.',
                    422,
                    ['language_id' => 'Selected programming language is not active.']
                );
            }
            return $requestedId;
        }

        $languages = $this->exercises->listActiveLanguages();
        if ($languages === []) {
            throw new ApiException('no_language', 'No active programming languages exist.', 409);
        }

        return (int) $languages[0]['id'];
    }

    private function canEdit(array $actor, int $ownerId): bool
    {
        return $actor['role'] === 'admin' || (int) $actor['id'] === $ownerId;
    }

    private function requireCanEdit(array $actor, int $ownerId): void
    {
        if (!$this->canEdit($actor, $ownerId)) {
            throw new ApiException('forbidden', 'You can only edit coding exercises that you created.', 403);
        }
    }

    private function formatSummary(array $row, array $actor): array
    {
        $ownerId = (int) $row['created_by'];

        return [
            'id'                    => (int) $row['id'],
            'lesson_id'             => (int) $row['lesson_id'],
            'title'                 => $row['title'],
            'difficulty'            => $row['difficulty'],
            'xp_reward'             => (int) $row['xp_reward'],
            'is_published'          => (int) $row['is_published'] === 1,
            'language_id'           => (int) $row['language_id'],
            'language_name'         => $row['language_name'],
            'created_by'            => $ownerId,
            'author_name'           => $row['author_name'],
            'can_edit'              => $this->canEdit($actor, $ownerId),
            'total_tests'           => (int) ($row['total_tests'] ?? 0),
            'approved_tests'        => (int) ($row['approved_tests'] ?? 0),
            'hidden_approved_tests' => (int) ($row['hidden_approved_tests'] ?? 0),
            'draft_tests'           => (int) ($row['draft_tests'] ?? 0),
            'updated_at'            => $row['updated_at'],
        ];
    }

    private function formatFull(array $row, array $actor): array
    {
        $ownerId = (int) $row['created_by'];

        return [
            'id'                 => (int) $row['id'],
            'lesson_id'          => (int) $row['lesson_id'],
            'lesson_title'       => $row['lesson_title'],
            'path_id'            => (int) $row['path_id'],
            'title'              => $row['title'],
            'instructions_md'    => $row['instructions_md'],
            'starter_code'       => $row['starter_code'],
            'reference_solution' => $row['reference_solution'],
            'language_id'        => (int) $row['language_id'],
            'language_name'      => $row['language_name'],
            'io_mode'            => $row['io_mode'],
            'difficulty'         => $row['difficulty'],
            'xp_reward'          => (int) $row['xp_reward'],
            'time_limit_ms'      => (int) $row['time_limit_ms'],
            'memory_limit_kb'    => (int) $row['memory_limit_kb'],
            'is_published'       => (int) $row['is_published'] === 1,
            'created_by'         => $ownerId,
            'author_name'        => $row['author_name'],
            'can_edit'           => $this->canEdit($actor, $ownerId),
            'updated_at'         => $row['updated_at'],
        ];
    }

    private static function formatTest(array $row): array
    {
        return [
            'id'              => (int) $row['id'],
            'exercise_id'     => (int) $row['exercise_id'],
            'stdin'           => (string) $row['stdin'],
            'expected_stdout' => (string) $row['expected_stdout'],
            'is_hidden'       => (int) $row['is_hidden'] === 1,
            'weight'          => (int) $row['weight'],
            'compare_mode'    => $row['compare_mode'],
            'source'          => $row['source'],
            'status'          => $row['status'],
            'category'        => $row['category'],
            'order_no'        => (int) $row['order_no'],
        ];
    }

    /** @param list<array<string,mixed>> $tests */
    private function findFormattedTest(array $tests, int $testId): ?array
    {
        foreach ($tests as $test) {
            if ($test['id'] === $testId) {
                return $test;
            }
        }

        return null;
    }
}