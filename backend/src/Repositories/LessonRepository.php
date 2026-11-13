<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL about lessons. */
final class LessonRepository
{
    /**
     * Published lessons of a path in order, with this learner's completion flag and
     * whether the lesson has a quiz (with questions) or published coding exercises.
     */
    public function listForPath(int $pathId, int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT l.id, l.title, l.order_no, l.xp_reward,
                    (lp.status = 'completed') AS completed,
                    (SELECT COUNT(*) FROM quizzes q
                       JOIN questions qu ON qu.quiz_id = q.id
                      WHERE q.lesson_id = l.id) AS has_quiz,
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

    /** Used by the content importer. Returns "created" or "updated". */
    public function upsertFromContent(
        int $pathId,
        int $orderNo,
        string $title,
        string $contentMd,
        int $xpReward,
        int $createdBy
    ): string {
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

            return 'updated';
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

        return 'created';
    }
}