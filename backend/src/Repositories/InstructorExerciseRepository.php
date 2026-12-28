<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL for instructor management of coding exercises and their test cases. */
final class InstructorExerciseRepository
{
    public function listActiveLanguages(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, name, slug, judge0_language_id
               FROM programming_languages
              WHERE is_active = 1
              ORDER BY id ASC'
        );

        return $stmt->fetchAll();
    }

    public function languageExists(int $languageId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM programming_languages WHERE id = :id AND is_active = 1 LIMIT 1'
        );
        $stmt->execute(['id' => $languageId]);

        return $stmt->fetchColumn() !== false;
    }

    /** All coding exercises for a lesson (draft + published) with test counts. */
    public function listByLesson(int $lessonId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.id, e.lesson_id, e.title, e.difficulty, e.xp_reward,
                    e.is_published, e.language_id, pl.name AS language_name,
                    e.created_by, COALESCE(u.display_name, 'System') AS author_name,
                    e.updated_at,
                    (SELECT COUNT(*) FROM exercise_test_cases t WHERE t.exercise_id = e.id) AS total_tests,
                    (SELECT COUNT(*) FROM exercise_test_cases t WHERE t.exercise_id = e.id AND t.status = 'approved') AS approved_tests,
                    (SELECT COUNT(*) FROM exercise_test_cases t WHERE t.exercise_id = e.id AND t.status = 'approved' AND t.is_hidden = 1) AS hidden_approved_tests,
                    (SELECT COUNT(*) FROM exercise_test_cases t WHERE t.exercise_id = e.id AND t.status = 'draft') AS draft_tests
               FROM coding_exercises e
               JOIN programming_languages pl ON pl.id = e.language_id
               LEFT JOIN users u ON u.id = e.created_by
              WHERE e.lesson_id = :lesson_id
              ORDER BY e.id ASC"
        );
        $stmt->execute(['lesson_id' => $lessonId]);

        return $stmt->fetchAll();
    }

    /**
     * Full exercise including reference_solution and Judge0 language id.
     * Instructor/admin only — never call this from learner controllers.
     */
    public function findWithOwnerAndLanguage(int $exerciseId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.id, e.lesson_id, e.title, e.instructions_md, e.starter_code,
                    e.language_id, e.io_mode, e.reference_solution, e.difficulty,
                    e.xp_reward, e.time_limit_ms, e.memory_limit_kb,
                    e.is_published, e.created_by, e.updated_at,
                    l.path_id, l.title AS lesson_title,
                    pl.name AS language_name, pl.judge0_language_id,
                    COALESCE(u.display_name, 'System') AS author_name
               FROM coding_exercises e
               JOIN lessons l ON l.id = e.lesson_id
               JOIN programming_languages pl ON pl.id = e.language_id
               LEFT JOIN users u ON u.id = e.created_by
              WHERE e.id = :id
              LIMIT 1"
        );
        $stmt->execute(['id' => $exerciseId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** All test cases (visible, hidden, draft, approved) ordered for the builder and grader. */
    public function listTests(int $exerciseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, exercise_id, stdin, expected_stdout, is_hidden, weight,
                    compare_mode, source, status, category, order_no
               FROM exercise_test_cases
              WHERE exercise_id = :exercise_id
              ORDER BY order_no ASC, id ASC'
        );
        $stmt->execute(['exercise_id' => $exerciseId]);

        return $stmt->fetchAll();
    }

    public function findTestWithOwner(int $testId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.exercise_id, t.stdin, t.expected_stdout, t.is_hidden, t.weight,
                    t.compare_mode, t.source, t.status, t.category, t.order_no,
                    e.title AS exercise_title, e.is_published, e.created_by
               FROM exercise_test_cases t
               JOIN coding_exercises e ON e.id = t.exercise_id
              WHERE t.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $testId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function countApprovedTests(int $exerciseId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM exercise_test_cases WHERE exercise_id = :exercise_id AND status = 'approved'"
        );
        $stmt->execute(['exercise_id' => $exerciseId]);

        return (int) $stmt->fetchColumn();
    }

    public function nextTestOrderNo(int $exerciseId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(order_no), 0) + 1 FROM exercise_test_cases WHERE exercise_id = :exercise_id'
        );
        $stmt->execute(['exercise_id' => $exerciseId]);

        return (int) $stmt->fetchColumn();
    }

    /** New exercises always start as unpublished drafts until validated and published. */
    public function createExercise(array $data, int $createdBy): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "INSERT INTO coding_exercises
                (lesson_id, title, instructions_md, starter_code, language_id, io_mode,
                 reference_solution, difficulty, xp_reward, time_limit_ms, memory_limit_kb,
                 is_published, created_by)
             VALUES
                (:lesson_id, :title, :instructions_md, :starter_code, :language_id, 'stdio',
                 :reference_solution, :difficulty, :xp_reward, :time_limit_ms, :memory_limit_kb,
                 0, :created_by)"
        );
        $stmt->execute([
            'lesson_id'          => $data['lesson_id'],
            'title'              => $data['title'],
            'instructions_md'    => $data['instructions_md'],
            'starter_code'       => $data['starter_code'],
            'language_id'        => $data['language_id'],
            'reference_solution' => $data['reference_solution'],
            'difficulty'         => $data['difficulty'],
            'xp_reward'          => $data['xp_reward'],
            'time_limit_ms'      => $data['time_limit_ms'],
            'memory_limit_kb'    => $data['memory_limit_kb'],
            'created_by'         => $createdBy,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /** Updates exercise fields without altering is_published (use /publish and /unpublish). */
    public function updateExercise(int $exerciseId, array $data): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE coding_exercises
                SET title = :title,
                    instructions_md = :instructions_md,
                    starter_code = :starter_code,
                    language_id = :language_id,
                    reference_solution = :reference_solution,
                    difficulty = :difficulty,
                    xp_reward = :xp_reward,
                    time_limit_ms = :time_limit_ms,
                    memory_limit_kb = :memory_limit_kb
              WHERE id = :id'
        );
        $stmt->execute([
            'title'              => $data['title'],
            'instructions_md'    => $data['instructions_md'],
            'starter_code'       => $data['starter_code'],
            'language_id'        => $data['language_id'],
            'reference_solution' => $data['reference_solution'],
            'difficulty'         => $data['difficulty'],
            'xp_reward'          => $data['xp_reward'],
            'time_limit_ms'      => $data['time_limit_ms'],
            'memory_limit_kb'    => $data['memory_limit_kb'],
            'id'                 => $exerciseId,
        ]);
    }

    public function setPublished(int $exerciseId, bool $isPublished): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE coding_exercises SET is_published = :is_published WHERE id = :id'
        );
        $stmt->execute(['is_published' => $isPublished ? 1 : 0, 'id' => $exerciseId]);
    }

    public function deleteExercise(int $exerciseId): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM coding_exercises WHERE id = :id');
        $stmt->execute(['id' => $exerciseId]);

        return $stmt->rowCount() > 0;
    }

    public function createTest(int $exerciseId, array $data, int $orderNo, string $source = 'manual'): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO exercise_test_cases
                (exercise_id, stdin, expected_stdout, is_hidden, weight, compare_mode, source, status, category, order_no)
             VALUES
                (:exercise_id, :stdin, :expected_stdout, :is_hidden, :weight, :compare_mode, :source, :status, :category, :order_no)'
        );
        $stmt->execute([
            'exercise_id'     => $exerciseId,
            'stdin'           => $data['stdin'],
            'expected_stdout' => $data['expected_stdout'],
            'is_hidden'       => $data['is_hidden'] ? 1 : 0,
            'weight'          => $data['weight'],
            'compare_mode'    => $data['compare_mode'],
            'source'          => $source,
            'status'          => $data['status'],
            'category'        => $data['category'],
            'order_no'        => $orderNo,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function updateTest(int $testId, array $data, int $orderNo): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE exercise_test_cases
                SET stdin = :stdin,
                    expected_stdout = :expected_stdout,
                    is_hidden = :is_hidden,
                    weight = :weight,
                    compare_mode = :compare_mode,
                    status = :status,
                    category = :category,
                    order_no = :order_no
              WHERE id = :id'
        );
        $stmt->execute([
            'stdin'           => $data['stdin'],
            'expected_stdout' => $data['expected_stdout'],
            'is_hidden'       => $data['is_hidden'] ? 1 : 0,
            'weight'          => $data['weight'],
            'compare_mode'    => $data['compare_mode'],
            'status'          => $data['status'],
            'category'        => $data['category'],
            'order_no'        => $orderNo,
            'id'              => $testId,
        ]);
    }

    public function deleteTest(int $testId): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM exercise_test_cases WHERE id = :id');
        $stmt->execute(['id' => $testId]);

        return $stmt->rowCount() > 0;
    }
}