<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL about learning paths. */
final class PathRepository
{
    /** Instructors and admins can inspect all published lessons without sequential locks. */
    public function isStaffUser(int $userId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT 1 FROM users WHERE id = :id AND role IN ('instructor', 'admin') LIMIT 1"
        );
        $stmt->execute(['id' =>$userId]);

        return $stmt->fetchColumn() !== false;
    }

    /** Published paths (of published courses), with language/course info and this learner's counts. */
    public function listPublishedWithProgress(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.course_id, c.title AS course_title,
                    pl.id AS language_id, pl.name AS language_name, pl.slug AS language_slug,
                    p.title, p.description, p.difficulty_level,
                    (SELECT COUNT(*) FROM lessons l
                      WHERE l.path_id = p.id AND l.is_published = 1) AS lesson_count,
                    (SELECT COUNT(*) FROM lessons l
                       JOIN lesson_progress lp ON lp.lesson_id = l.id
                        AND lp.user_id = :user_id AND lp.status = 'completed'
                      WHERE l.path_id = p.id AND l.is_published = 1) AS completed_count
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id AND c.is_published = 1
               JOIN programming_languages pl ON pl.id = c.language_id
              WHERE p.is_published = 1
              ORDER BY pl.id ASC, c.id ASC, p.order_no ASC, p.id ASC"
        );
        $stmt->execute(['user_id' =>$userId]);

        return $stmt->fetchAll();
    }

    public function findPublishedById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.course_id, c.title AS course_title,
                    pl.id AS language_id, pl.name AS language_name, pl.slug AS language_slug,
                    p.title, p.description, p.difficulty_level
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id AND c.is_published = 1
               JOIN programming_languages pl ON pl.id = c.language_id
              WHERE p.id = :id AND p.is_published = 1
              LIMIT 1'
        );
        $stmt->execute(['id' =>$id]);
        $row =$stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Used by the content importer: the path's id and who owns it. */
    public function findIdAndOwnerByTitle(string $title): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, created_by FROM learning_paths WHERE title = :title LIMIT 1'
        );
        $stmt->execute(['title' =>$title]);
        $row =$stmt->fetch();

        return $row === false ? null : $row;
    }

    // -----------------------------------------------------------------
    // Instructor management queries
    // -----------------------------------------------------------------

    /** Available courses for the path creation form. */
    public function listCourses(): array
    {
        $stmt = Database::connection()->query(
            'SELECT c.id, c.title, pl.name AS language_name
               FROM courses c
               JOIN programming_languages pl ON pl.id = c.language_id
              ORDER BY c.id ASC'
        );

        return $stmt->fetchAll();
    }

    public function courseExists(int $courseId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM courses WHERE id = :id LIMIT 1');
        $stmt->execute(['id' =>$courseId]);

        return $stmt->fetchColumn() !== false;
    }

    /** All paths (published and draft) with lesson counts and author info. */
    public function listAllForInstructor(): array
    {
        $stmt = Database::connection()->query(
            "SELECT p.id, p.course_id, c.title AS course_title, p.title, p.description,
                    p.difficulty_level, p.order_no, p.is_published, p.created_by,
                    COALESCE(u.display_name, 'System') AS author_name,
                    p.updated_at,
                    (SELECT COUNT(*) FROM lessons l WHERE l.path_id = p.id) AS lesson_count,
                    (SELECT COUNT(*) FROM lessons l WHERE l.path_id = p.id AND l.is_published = 1) AS published_lesson_count
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id
               LEFT JOIN users u ON u.id = p.created_by
              ORDER BY p.order_no ASC, p.id ASC"
        );

        return $stmt->fetchAll();
    }

    /** Any path by id (draft or published) for instructor read/edit checks. */
    public function findByIdForInstructor(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.course_id, c.title AS course_title, p.title, p.description,
                    p.difficulty_level, p.order_no, p.is_published, p.created_by,
                    COALESCE(u.display_name, 'System') AS author_name,
                    p.updated_at,
                    (SELECT COUNT(*) FROM lessons l WHERE l.path_id = p.id) AS lesson_count,
                    (SELECT COUNT(*) FROM lessons l WHERE l.path_id = p.id AND l.is_published = 1) AS published_lesson_count
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id
               LEFT JOIN users u ON u.id = p.created_by
              WHERE p.id = :id
              LIMIT 1"
        );
        $stmt->execute(['id' =>$id]);
        $row =$stmt->fetch();

        return $row === false ? null : $row;
    }

    public function nextOrderNo(int $courseId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(order_no), 0) + 1 FROM learning_paths WHERE course_id = :course_id'
        );
        $stmt->execute(['course_id' =>$courseId]);

        return (int) $stmt->fetchColumn();
    }

    public function create(
        int $courseId,
        string $title,
        ?string $description,
        string $difficulty,
        int $orderNo,
        bool $isPublished,
        int $createdBy
    ): int {
        $pdo = Database::connection();$stmt = $pdo->prepare( 'INSERT INTO learning_paths (course_id, title, description, difficulty_level, order_no, is_published, created_by) VALUES (:course_id, :title, :description, :difficulty_level, :order_no, :is_published, :created_by)' );$stmt->execute([
            'course_id'        => $courseId,
            'title'            => $title,
            'description'      => $description,
            'difficulty_level' => $difficulty,
            'order_no'         => $orderNo,
            'is_published'     => $isPublished ? 1 : 0,
            'created_by'       => $createdBy,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $title,
        ?string $description,
        string $difficulty,
        int $orderNo,
        bool $isPublished
    ): void {
        $stmt = Database::connection()->prepare( 'UPDATE learning_paths SET title = :title, description = :description, difficulty_level = :difficulty_level, order_no = :order_no, is_published = :is_published WHERE id = :id' );$stmt->execute([
            'title'            => $title,
            'description'      => $description,
            'difficulty_level' => $difficulty,
            'order_no'         => $orderNo,
            'is_published'     => $isPublished ? 1 : 0,
            'id'               => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM learning_paths WHERE id = :id');
        $stmt->execute(['id' =>$id]);

        return $stmt->rowCount() > 0;
    }

    /** Summary counts shown on Instructor Home. */
    public function instructorSummary(int $userId): array
    {
        $pdo = Database::connection();

        $ownPaths =$pdo->prepare('SELECT COUNT(*) FROM learning_paths WHERE created_by = :uid');
        $ownPaths->execute(['uid' =>$userId]);

        $ownLessons =$pdo->prepare('SELECT COUNT(*) FROM lessons WHERE created_by = :uid');
        $ownLessons->execute(['uid' =>$userId]);

        $ownExercises =$pdo->prepare('SELECT COUNT(*) FROM coding_exercises WHERE created_by = :uid');
        $ownExercises->execute(['uid' =>$userId]);

        return [
            'total_paths'       => (int) $pdo->query('SELECT COUNT(*) FROM learning_paths')->fetchColumn(),
            'published_paths'   => (int) $pdo->query('SELECT COUNT(*) FROM learning_paths WHERE is_published = 1')->fetchColumn(),
            'total_lessons'     => (int) $pdo->query('SELECT COUNT(*) FROM lessons')->fetchColumn(),
            'published_lessons' => (int) $pdo->query('SELECT COUNT(*) FROM lessons WHERE is_published = 1')->fetchColumn(),
            'total_quizzes'     => (int) $pdo->query('SELECT COUNT(*) FROM quizzes')->fetchColumn(),
            'total_exercises'   => (int) $pdo->query('SELECT COUNT(*) FROM coding_exercises')->fetchColumn(),
            'own_paths'         => (int) $ownPaths->fetchColumn(),
            'own_lessons'       => (int) $ownLessons->fetchColumn(),
            'own_exercises'     => (int) $ownExercises->fetchColumn(),
        ];
    }
}