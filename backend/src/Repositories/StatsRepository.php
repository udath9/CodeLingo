<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use PDO;

/** Read-only SQL for the dashboard and the leaderboard. */
final class StatsRepository
{
    /** @return array<string,int> local date (Y-m-d) => XP earned that day */
    public function xpByDate(int $userId, string $fromDate, string $toDate): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT activity_date, xp_earned
               FROM daily_activity
              WHERE user_id = :user_id AND activity_date BETWEEN :from_date AND :to_date'
        );
        $stmt->execute(['user_id' => $userId, 'from_date' => $fromDate, 'to_date' => $toDate]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['activity_date']] = (int) $row['xp_earned'];
        }

        return $map;
    }

    /** @return array{attempts: int, passed_count: int} */
    public function quizTotals(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS attempts,
                    COUNT(DISTINCT CASE WHEN passed = 1 THEN quiz_id END) AS passed_count
               FROM quiz_attempts
              WHERE user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return ['attempts' => (int) ($row['attempts'] ?? 0), 'passed_count' => (int) ($row['passed_count'] ?? 0)];
    }

    public function recentQuizAttempts(int $userId, int $limit): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT qa.id, qa.score, qa.total, qa.percent, qa.passed, qa.submitted_at,
                    q.id AS quiz_id, l.id AS lesson_id, l.title AS lesson_title
               FROM quiz_attempts qa
               JOIN quizzes q ON q.id = qa.quiz_id
               JOIN lessons l ON l.id = q.lesson_id
              WHERE qa.user_id = :user_id
              ORDER BY qa.id DESC
              LIMIT :row_limit'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** @return array{attempts: int, passed_count: int} */
    public function exerciseTotals(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) AS attempts,
                    COUNT(DISTINCT CASE WHEN status = 'passed' THEN exercise_id END) AS passed_count
               FROM exercise_attempts
              WHERE user_id = :user_id"
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();

        return ['attempts' => (int) ($row['attempts'] ?? 0), 'passed_count' => (int) ($row['passed_count'] ?? 0)];
    }

    /** Top learners by XP earned since $sinceUtc. Only active learners who have not opted out. */
    public function leaderboardTop(string $sinceUtc, int $limit): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT u.id, u.display_name, ls.level, SUM(e.xp) AS xp
               FROM xp_events e
               JOIN users u ON u.id = e.user_id
                           AND u.deleted_at IS NULL AND u.status = 'active' AND u.show_on_leaderboard = 1
               JOIN learner_stats ls ON ls.user_id = u.id
              WHERE e.created_at >= :since
              GROUP BY u.id, u.display_name, ls.level
             HAVING SUM(e.xp) > 0
              ORDER BY xp DESC, u.id ASC
              LIMIT :row_limit"
        );
        $stmt->bindValue(':since', $sinceUtc);
        $stmt->bindValue(':row_limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function xpSince(int $userId, string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(xp), 0) FROM xp_events WHERE user_id = :user_id AND created_at >= :since'
        );
        $stmt->execute(['user_id' => $userId, 'since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    /** How many leaderboard learners earned MORE XP than $xp since $sinceUtc (a learner's rank is this + 1). */
    public function countWithMoreXp(string $sinceUtc, int $xp): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM (
                 SELECT e.user_id
                   FROM xp_events e
                   JOIN users u ON u.id = e.user_id
                               AND u.deleted_at IS NULL AND u.status = 'active' AND u.show_on_leaderboard = 1
                  WHERE e.created_at >= :since
                  GROUP BY e.user_id
                 HAVING SUM(e.xp) > :min_xp
             ) t"
        );
        $stmt->bindValue(':since', $sinceUtc);
        $stmt->bindValue(':min_xp', $xp, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }
}