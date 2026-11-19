<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use CodeLingo\Support\Transaction;

/** All SQL about coding exercises, their tests and the learners' attempts. */
final class ExerciseRepository
{
    /** A published exercise for learners. This query never selects reference_solution. */
    public function findPublished(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.id, e.lesson_id, e.title, e.instructions_md, e.starter_code, e.difficulty, e.xp_reward,
                    e.time_limit_ms, e.memory_limit_kb, l.title AS lesson_title, pl.judge0_language_id
               FROM coding_exercises e
               JOIN lessons l ON l.id = e.lesson_id AND l.is_published = 1
               JOIN learning_paths p ON p.id = l.path_id AND p.is_published = 1
               JOIN programming_languages pl ON pl.id = e.language_id AND pl.is_active = 1
              WHERE e.id = :id AND e.is_published = 1
              LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** The published exercises of a lesson, with whether this learner has passed each one. */
    public function listForLesson(int $lessonId, int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.id, e.title, e.difficulty, e.xp_reward,
                    EXISTS (SELECT 1 FROM exercise_attempts a
                             WHERE a.exercise_id = e.id AND a.user_id = :user_id AND a.status = 'passed') AS passed
               FROM coding_exercises e
              WHERE e.lesson_id = :lesson_id AND e.is_published = 1
              ORDER BY e.id"
        );
        $stmt->execute(['user_id' => $userId, 'lesson_id' => $lessonId]);

        return array_map(static fn (array $row): array => [
            'id'         => (int) $row['id'],
            'title'      => $row['title'],
            'difficulty' => $row['difficulty'],
            'xp_reward'  => (int) $row['xp_reward'],
            'passed'     => (int) $row['passed'] === 1,
        ], $stmt->fetchAll());
    }

    /**
     * The approved tests of an exercise (hidden ones included). Only services may use this;
     * they decide what a learner is allowed to see.
     */
    public function tests(int $exerciseId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, stdin, expected_stdout, is_hidden, compare_mode, category
               FROM exercise_test_cases
              WHERE exercise_id = :exercise_id AND status = 'approved'
              ORDER BY order_no, id"
        );
        $stmt->execute(['exercise_id' => $exerciseId]);

        return array_map(static fn (array $row): array => [
            'id'              => (int) $row['id'],
            'stdin'           => (string) $row['stdin'],
            'expected_stdout' => (string) $row['expected_stdout'],
            'is_hidden'       => (int) $row['is_hidden'] === 1,
            'compare_mode'    => (string) $row['compare_mode'],
            'category'        => $row['category'],
        ], $stmt->fetchAll());
    }

    public function hasPassed(int $userId, int $exerciseId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT 1 FROM exercise_attempts WHERE user_id = :user_id AND exercise_id = :exercise_id AND status = 'passed' LIMIT 1"
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId]);

        return $stmt->fetchColumn() !== false;
    }

    public function attemptCount(int $userId, int $exerciseId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM exercise_attempts WHERE user_id = :user_id AND exercise_id = :exercise_id'
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId]);

        return (int) $stmt->fetchColumn();
    }

    public function lastAttemptCode(int $userId, int $exerciseId): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT submitted_code FROM exercise_attempts
              WHERE user_id = :user_id AND exercise_id = :exercise_id
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId]);
        $code = $stmt->fetchColumn();

        return $code === false ? null : (string) $code;
    }

        /** How many AI hints this learner was given on the exercise. Each one costs XP; failed calls do not count. */
    public function hintsUsed(int $userId, int $exerciseId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_interactions
              WHERE user_id = :user_id AND exercise_id = :exercise_id AND kind = 'hint' AND status IN ('ok', 'cached')"
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId]);

        return (int) $stmt->fetchColumn();
    }

    /** The code submitted in an attempt. Used to build hints from the learner's own saved code. */
    public function attemptCode(int $attemptId): ?string
    {
        $stmt = Database::connection()->prepare('SELECT submitted_code FROM exercise_attempts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $attemptId]);
        $code = $stmt->fetchColumn();

        return $code === false ? null : (string) $code;
    }

    /**
     * Saves a finished attempt and its per-test results together (all or nothing). Returns the attempt id.
     *
     * @param array<string,mixed> $graded the result of ExerciseGrader::grade()
     */
    public function saveAttempt(int $userId, int $exerciseId, string $code, array $graded, int $hintsUsed, int $xpAwarded): int
    {
        return (int) Transaction::run(function () use ($userId, $exerciseId, $code, $graded, $hintsUsed, $xpAwarded): int {
            $pdo = Database::connection();
            $now = gmdate('Y-m-d H:i:s');

            $stmt = $pdo->prepare(
                'INSERT INTO exercise_attempts
                    (user_id, exercise_id, submitted_code, status, tests_passed, tests_total, hints_used, xp_awarded, submitted_at, finished_at)
                 VALUES
                    (:user_id, :exercise_id, :submitted_code, :status, :tests_passed, :tests_total, :hints_used, :xp_awarded, :submitted_at, :finished_at)'
            );
            $stmt->execute([
                'user_id'        => $userId,
                'exercise_id'    => $exerciseId,
                'submitted_code' => $code,
                'status'         => $graded['passed'] ? 'passed' : 'failed',
                'tests_passed'   => $graded['tests_passed'],
                'tests_total'    => $graded['tests_total'],
                'hints_used'     => $hintsUsed,
                'xp_awarded'     => $xpAwarded,
                'submitted_at'   => $now,
                'finished_at'    => $now,
            ]);
            $attemptId = (int) $pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT INTO exercise_attempt_results (attempt_id, test_case_id, status, actual_stdout, stderr, time_ms, memory_kb)
                 VALUES (:attempt_id, :test_case_id, :status, :actual_stdout, :stderr, :time_ms, :memory_kb)'
            );
            foreach ($graded['results'] as $row) {
                $insert->execute([
                    'attempt_id'    => $attemptId,
                    'test_case_id'  => $row['test_id'],
                    'status'        => $row['status'],
                    'actual_stdout' => $row['actual_stdout'],
                    'stderr'        => $row['stderr'],
                    'time_ms'       => $row['time_ms'],
                    'memory_kb'     => $row['memory_kb'],
                ]);
            }

            return $attemptId;
        });
    }

    public function findAttempt(int $attemptId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.id, a.user_id, a.exercise_id, a.status, a.tests_passed, a.tests_total, a.hints_used, a.xp_awarded,
                    a.submitted_at, e.lesson_id
               FROM exercise_attempts a
               JOIN coding_exercises e ON e.id = a.exercise_id
              WHERE a.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $attemptId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** The stored results of an attempt, in the same shape ExerciseGrader produces. */
    public function attemptResults(int $attemptId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.test_case_id, r.status, r.actual_stdout, r.stderr, r.time_ms, r.memory_kb,
                    t.is_hidden, t.category, t.stdin, t.expected_stdout
               FROM exercise_attempt_results r
               JOIN exercise_test_cases t ON t.id = r.test_case_id
              WHERE r.attempt_id = :attempt_id
              ORDER BY t.order_no, t.id'
        );
        $stmt->execute(['attempt_id' => $attemptId]);

        return array_map(static fn (array $row): array => [
            'test_id'         => (int) $row['test_case_id'],
            'hidden'          => (int) $row['is_hidden'] === 1,
            'category'        => $row['category'],
            'status'          => $row['status'],
            'stdin'           => (string) $row['stdin'],
            'expected_stdout' => (string) $row['expected_stdout'],
            'actual_stdout'   => (string) $row['actual_stdout'],
            'stderr'          => (string) $row['stderr'],
            'time_ms'         => $row['time_ms'] === null ? null : (int) $row['time_ms'],
            'memory_kb'       => $row['memory_kb'] === null ? null : (int) $row['memory_kb'],
        ], $stmt->fetchAll());
    }

    /** Used by the content importer: the programming language of the course a path belongs to. */
    public function languageIdForPath(int $pathId): ?int
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.language_id FROM learning_paths p JOIN courses c ON c.id = p.course_id WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $pathId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Used by the content importer: creates or updates an exercise and replaces all its tests.
     * (Old attempt results for this exercise are removed with the old tests.)
     *
     * @param array<string,mixed> $parsed the result of ExerciseContentParser::parse()
     * @return array{id: int, action: string} the exercise id and "created" or "updated"
     */
    public function replaceExercise(int $lessonId, int $languageId, int $createdBy, array $parsed): array
    {
        $result = Transaction::run(function () use ($lessonId, $languageId, $createdBy, $parsed): array {
            $pdo = Database::connection();

            $constraints = $parsed['constraints'] === null
                ? null
                : json_encode($parsed['constraints'], JSON_THROW_ON_ERROR);

            $find = $pdo->prepare('SELECT id FROM coding_exercises WHERE lesson_id = :lesson_id AND title = :title LIMIT 1');
            $find->execute(['lesson_id' => $lessonId, 'title' => $parsed['title']]);
            $id = $find->fetchColumn();

            $fields = [
                'instructions_md'    => $parsed['instructions_md'],
                'starter_code'       => $parsed['starter_code'],
                'language_id'        => $languageId,
                'reference_solution' => $parsed['reference_solution'],
                'difficulty'         => $parsed['difficulty'],
                'xp_reward'          => $parsed['xp'],
                'time_limit_ms'      => $parsed['time_limit_ms'],
                'constraints_json'   => $constraints,
            ];

            if ($id !== false) {
                $exerciseId = (int) $id;
                $update = $pdo->prepare(
                    'UPDATE coding_exercises
                        SET instructions_md = :instructions_md, starter_code = :starter_code, language_id = :language_id,
                            reference_solution = :reference_solution, difficulty = :difficulty, xp_reward = :xp_reward,
                            time_limit_ms = :time_limit_ms, constraints_json = :constraints_json, is_published = 1
                      WHERE id = :id'
                );
                $update->execute($fields + ['id' => $exerciseId]);

                $delete = $pdo->prepare('DELETE FROM exercise_test_cases WHERE exercise_id = :exercise_id');
                $delete->execute(['exercise_id' => $exerciseId]);
                $action = 'updated';
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO coding_exercises
                        (lesson_id, title, instructions_md, starter_code, language_id, reference_solution, difficulty,
                         xp_reward, time_limit_ms, constraints_json, is_published, created_by)
                     VALUES
                        (:lesson_id, :title, :instructions_md, :starter_code, :language_id, :reference_solution, :difficulty,
                         :xp_reward, :time_limit_ms, :constraints_json, 1, :created_by)'
                );
                $insert->execute($fields + ['lesson_id' => $lessonId, 'title' => $parsed['title'], 'created_by' => $createdBy]);
                $exerciseId = (int) $pdo->lastInsertId();
                $action = 'created';
            }

            $insertTest = $pdo->prepare(
                "INSERT INTO exercise_test_cases
                    (exercise_id, stdin, expected_stdout, is_hidden, weight, compare_mode, source, status, category, order_no)
                 VALUES
                    (:exercise_id, :stdin, :expected_stdout, :is_hidden, 1, :compare_mode, 'manual', 'approved', :category, :order_no)"
            );
            foreach ($parsed['tests'] as $index => $test) {
                $insertTest->execute([
                    'exercise_id'     => $exerciseId,
                    'stdin'           => $test['stdin'],
                    'expected_stdout' => $test['expected'],
                    'is_hidden'       => $test['visible'] ? 0 : 1,
                    'compare_mode'    => $test['compare'],
                    'category'        => $test['category'],
                    'order_no'        => $index + 1,
                ]);
            }

            return ['id' => $exerciseId, 'action' => $action];
        });

        return $result;
    }

    /** Only for the validate-exercises command: published exercises WITH their reference solutions. */
    public function listForValidation(): array
    {
        $stmt = Database::connection()->query(
            'SELECT e.id, e.title, e.reference_solution, e.time_limit_ms, e.memory_limit_kb, pl.judge0_language_id
               FROM coding_exercises e
               JOIN programming_languages pl ON pl.id = e.language_id
              WHERE e.is_published = 1
              ORDER BY e.id'
        );

        return $stmt->fetchAll();
    }
}