<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL about learning paths. */
final class PathRepository
{
    /** Published paths (of published courses), with this learner's lesson counts. */
    public function listPublishedWithProgress(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.title, p.description, p.difficulty_level,
                    (SELECT COUNT(*) FROM lessons l
                      WHERE l.path_id = p.id AND l.is_published = 1) AS lesson_count,
                    (SELECT COUNT(*) FROM lessons l
                       JOIN lesson_progress lp ON lp.lesson_id = l.id
                        AND lp.user_id = :user_id AND lp.status = 'completed'
                      WHERE l.path_id = p.id AND l.is_published = 1) AS completed_count
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id AND c.is_published = 1
              WHERE p.is_published = 1
              ORDER BY p.order_no, p.id"
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetchAll();
    }

    public function findPublishedById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.title, p.description, p.difficulty_level
               FROM learning_paths p
               JOIN courses c ON c.id = p.course_id AND c.is_published = 1
              WHERE p.id = :id AND p.is_published = 1
              LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Used by the content importer: the path's id and who owns it. */
    public function findIdAndOwnerByTitle(string $title): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, created_by FROM learning_paths WHERE title = :title LIMIT 1'
        );
        $stmt->execute(['title' => $title]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}