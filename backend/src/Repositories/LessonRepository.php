<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL about lessons. */
final class LessonRepository
{
    /**
     * Published lessons of a path in order, with this learner's completion flag, the id of the
     * lesson's quiz (only if it has questions) and the number of published coding exercises.
     */
    public function listForPath(int $pathId, int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT l.id, l.title, l.order_no, l.xp_reward,
                    (lp.status = 'completed') AS completed,
                    (SELECT q.id FROM quizzes q
                      WHERE q.lesson_id = l.id
                        AND EXISTS (SELECT 1 FROM questions qu WHERE qu.quiz_id = q.id)
                      LIMIT 1) AS quiz_id,
                    (SELECT COUNT(*) FROM coding_exercises e
                      WHERE e.lesson_id = l.id AND e.is_published = 1) AS exercise_count
               FROM lessons l
               LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :user_id
              WHERE l.path_id = :path_id AND l.is_published = 1
              ORDER BY l.order_no, l.id"
        );
        $stmt->execute(['user_id' => $userId, 'path_id' => $pathId]);

        return $stmt->fetchAll();
    }

    /** The path id of a published lesson (in a published path), or null. */
    public function findPathId(int $lessonId): ?int
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.path_id
               FROM lessons l
               JOIN learning_paths p ON p.id = l.path_id AND p.is_published = 1
              WHERE l.id = :id AND l.is_published = 1
              LIMIT 1'
        );
        $stmt->execute(['id' => $lessonId]);
        $pathId = $stmt->fetchColumn();

        return $pathId === false ? null : (int) $pathId;
    }

    /** A published lesson (in a published path) with its Markdown content. */
    public function findPublishedById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.id, l.path_id, l.title, l.content_md, l.order_no, l.xp_reward
               FROM lessons l
               JOIN learning_paths p ON p.id = l.path_id AND p.is_published = 1
              WHERE l.id = :id AND l.is_published = 1
              LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Used by the content importer.
     *
     * @return array{id: int, action: string} the lesson id and "created" or "updated"
     */
    public function upsertFromContent(
        int $pathId,
        int $orderNo,
        string $title,
        string $contentMd,
        int $xpReward,
        int $createdBy
    ): array {
        $pdo = Database::connection();

        $find = $pdo->prepare('SELECT id FROM lessons WHERE path_id = :path_id AND order_no = :order_no LIMIT 1');
        $find->execute(['path_id' => $pathId, 'order_no' => $orderNo]);
        $id = $find->fetchColumn();

        if ($id !== false) {
            $update = $pdo->prepare(
                'UPDATE lessons
                    SET title = :title, content_md = :content_md, xp_reward = :xp_reward, is_published = 1
                  WHERE id = :id'
            );
            $update->execute([
                'title'      => $title,
                'content_md' => $contentMd,
                'xp_reward'  => $xpReward,
                'id'         => $id,
            ]);

            return ['id' => (int) $id, 'action' => 'updated'];
        }

        $insert = $pdo->prepare(
            'INSERT INTO lessons (path_id, title, content_md, order_no, xp_reward, is_published, created_by)
             VALUES (:path_id, :title, :content_md, :order_no, :xp_reward, 1, :created_by)'
        );
        $insert->execute([
            'path_id'    => $pathId,
            'title'      => $title,
            'content_md' => $contentMd,
            'order_no'   => $orderNo,
            'xp_reward'  => $xpReward,
            'created_by' => $createdBy,
        ]);

        return ['id' => (int) $pdo->lastInsertId(), 'action' => 'created'];
    }

    // -----------------------------------------------------------------
    // Instructor management queries
    // -----------------------------------------------------------------

    /** All lessons of a path (drafts + published) for the instructor list. */
    public function listAllForInstructorPath(int $pathId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT l.id, l.path_id, l.title, l.order_no, l.xp_reward, l.is_published,
                    l.created_by, COALESCE(u.display_name, 'System') AS author_name,
                    l.updated_at,
                    (SELECT COUNT(*) FROM quizzes q
                       JOIN questions qu ON qu.quiz_id = q.id
                      WHERE q.lesson_id = l.id) AS question_count,
                    (SELECT COUNT(*) FROM coding_exercises e
                      WHERE e.lesson_id = l.id) AS exercise_count
               FROM lessons l
               LEFT JOIN users u ON u.id = l.created_by
              WHERE l.path_id = :path_id
              ORDER BY l.order_no ASC, l.id ASC"
        );
        $stmt->execute(['path_id' => $pathId]);

        return $stmt->fetchAll();
    }

    /** Full lesson (including Markdown body and draft status) for the instructor editor. */
    public function findByIdForInstructor(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT l.id, l.path_id, l.title, l.content_md, l.order_no, l.xp_reward,
                    l.is_published, l.created_by,
                    COALESCE(u.display_name, 'System') AS author_name,
                    l.updated_at
               FROM lessons l
               LEFT JOIN users u ON u.id = l.created_by
              WHERE l.id = :id
              LIMIT 1"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function nextOrderNo(int $pathId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(order_no), 0) + 1 FROM lessons WHERE path_id = :path_id'
        );
        $stmt->execute(['path_id' => $pathId]);

        return (int) $stmt->fetchColumn();
    }

    public function create(
        int $pathId,
        string $title,
        string $contentMd,
        int $orderNo,
        int $xpReward,
        bool $isPublished,
        int $createdBy
    ): int {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO lessons (path_id, title, content_md, order_no, xp_reward, is_published, created_by)
             VALUES (:path_id, :title, :content_md, :order_no, :xp_reward, :is_published, :created_by)'
        );
        $stmt->execute([
            'path_id'      => $pathId,
            'title'        => $title,
            'content_md'   => $contentMd,
            'order_no'     => $orderNo,
            'xp_reward'    => $xpReward,
            'is_published' => $isPublished ? 1 : 0,
            'created_by'   => $createdBy,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $title,
        string $contentMd,
        int $orderNo,
        int $xpReward,
        bool $isPublished
    ): void {
        $stmt = Database::connection()->prepare(
            'UPDATE lessons
                SET title = :title,
                    content_md = :content_md,
                    order_no = :order_no,
                    xp_reward = :xp_reward,
                    is_published = :is_published
              WHERE id = :id'
        );
        $stmt->execute([
            'title'        => $title,
            'content_md'   => $contentMd,
            'order_no'     => $orderNo,
            'xp_reward'    => $xpReward,
            'is_published' => $isPublished ? 1 : 0,
            'id'           => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM lessons WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}