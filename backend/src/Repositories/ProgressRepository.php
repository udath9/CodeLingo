<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL about a learner's progress through lessons. */
final class ProgressRepository
{
    /** Marks a lesson completed. Safe to call twice (the first completion time is kept). */
    public function markCompleted(int $userId, int $lessonId): void
    {
        $now = gmdate('Y-m-d H:i:s');

        $stmt = Database::connection()->prepare(
            "INSERT INTO lesson_progress (user_id, lesson_id, status, completed_at)
             VALUES (:user_id, :lesson_id, 'completed', :completed_at)
             ON DUPLICATE KEY UPDATE
                 status = 'completed',
                 completed_at = IF(completed_at IS NULL, :completed_again, completed_at)"
        );
        $stmt->execute([
            'user_id'         => $userId,
            'lesson_id'       => $lessonId,
            'completed_at'    => $now,
            'completed_again' => $now,
        ]);
    }

    /** Has this learner passed the quiz that belongs to the lesson? */
    public function hasPassedQuiz(int $userId, int $lessonId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1
               FROM quiz_attempts qa
               JOIN quizzes q ON q.id = qa.quiz_id
              WHERE q.lesson_id = :lesson_id AND qa.user_id = :user_id AND qa.passed = 1
              LIMIT 1'
        );
        $stmt->execute(['lesson_id' => $lessonId, 'user_id' => $userId]);

        return $stmt->fetchColumn() !== false;
    }

    /** How many published coding exercises of the lesson has this learner not passed yet? */
    public function countUnpassedExercises(int $userId, int $lessonId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*)
               FROM coding_exercises e
              WHERE e.lesson_id = :lesson_id AND e.is_published = 1
                AND NOT EXISTS (
                    SELECT 1 FROM exercise_attempts a
                     WHERE a.exercise_id = e.id AND a.user_id = :user_id AND a.status = 'passed'
                )"
        );
        $stmt->execute(['lesson_id' => $lessonId, 'user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }
}