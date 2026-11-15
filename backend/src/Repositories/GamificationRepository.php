<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** SQL for the XP ledger, learner stats, daily activity and badges. */
final class GamificationRepository
{
    /** Makes sure the learner has a stats row (registration creates it, but be safe). */
    public function ensureStats(int $userId): void
    {
        $stmt = Database::connection()->prepare('INSERT IGNORE INTO learner_stats (user_id) VALUES (:user_id)');
        $stmt->execute(['user_id' => $userId]);
    }

    /**
     * Reads the stats row and LOCKS it until the transaction ends.
     * While we hold the lock, no other award for the same learner can run.
     */
    public function lockStats(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT total_xp, level, current_streak, longest_streak, last_activity_date
               FROM learner_stats
              WHERE user_id = :user_id
                FOR UPDATE'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetch() ?: $this->emptyStats();
    }

    /** Reads the stats row without locking (for the dashboard). */
    public function stats(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT total_xp, level, current_streak, longest_streak, last_activity_date
               FROM learner_stats
              WHERE user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->fetch() ?: $this->emptyStats();
    }

    public function userTimezone(int $userId): string
    {
        $stmt = Database::connection()->prepare('SELECT timezone FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $timezone = $stmt->fetchColumn();

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Asia/Colombo';
    }

    public function hasEvent(int $userId, string $type, int $sourceId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM xp_events
              WHERE user_id = :user_id AND source_type = :source_type AND source_id = :source_id
              LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'source_type' => $type, 'source_id' => $sourceId]);

        return $stmt->fetchColumn() !== false;
    }

    public function addEvent(int $userId, string $type, int $sourceId, int $xp, string $atUtc): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO xp_events (user_id, source_type, source_id, xp, created_at)
             VALUES (:user_id, :source_type, :source_id, :xp, :created_at)'
        );
        $stmt->execute([
            'user_id'     => $userId,
            'source_type' => $type,
            'source_id'   => $sourceId,
            'xp'          => $xp,
            'created_at'  => $atUtc,
        ]);
    }

    /** Total XP according to the ledger (the source of truth). */
    public function ledgerTotal(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COALESCE(SUM(xp), 0) FROM xp_events WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /** Adds to today's row in daily_activity (creating it if needed). $date is the learner's local date. */
    public function addDailyActivity(int $userId, string $date, int $xp, int $activities): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO daily_activity (user_id, activity_date, xp_earned, activities_count)
             VALUES (:user_id, :activity_date, :xp_earned, :activities_count)
             ON DUPLICATE KEY UPDATE
                 xp_earned = xp_earned + :xp_more,
                 activities_count = activities_count + :activities_more'
        );
        $stmt->execute([
            'user_id'          => $userId,
            'activity_date'    => $date,
            'xp_earned'        => $xp,
            'activities_count' => $activities,
            'xp_more'          => $xp,
            'activities_more'  => $activities,
        ]);
    }

    public function saveStats(int $userId, int $totalXp, int $level, int $current, int $longest, string $lastDate): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE learner_stats
                SET total_xp = :total_xp, level = :level, current_streak = :current_streak,
                    longest_streak = :longest_streak, last_activity_date = :last_activity_date
              WHERE user_id = :user_id'
        );
        $stmt->execute([
            'total_xp'           => $totalXp,
            'level'              => $level,
            'current_streak'     => $current,
            'longest_streak'     => $longest,
            'last_activity_date' => $lastDate,
            'user_id'            => $userId,
        ]);
    }

    /** Every badge that exists. */
    public function achievements(): array
    {
        $stmt = Database::connection()->query(
            'SELECT id, name, description, icon, criteria_type, criteria_value, xp_bonus FROM achievements ORDER BY id'
        );

        return $stmt->fetchAll();
    }

    /** @return array<int,string> badge id => time it was earned (UTC) */
    public function earnedMap(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT achievement_id, earned_at FROM user_achievements WHERE user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['achievement_id']] = (string) $row['earned_at'];
        }

        return $map;
    }

    /** Gives a badge. Returns false if the learner already had it. */
    public function addUserAchievement(int $userId, int $achievementId, string $atUtc): bool
    {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO user_achievements (user_id, achievement_id, earned_at)
             VALUES (:user_id, :achievement_id, :earned_at)'
        );
        $stmt->execute(['user_id' => $userId, 'achievement_id' => $achievementId, 'earned_at' => $atUtc]);

        return $stmt->rowCount() === 1;
    }

    /**
     * The learner's numbers for every badge criteria type except streak_days and level
     * (the service adds those from the stats row).
     *
     * @return array<string,int>
     */
    public function badgeStats(int $userId): array
    {
        return [
            'lessons_completed' => $this->scalar(
                "SELECT COUNT(*) FROM lesson_progress WHERE user_id = :user_id AND status = 'completed'",
                $userId
            ),
            'quizzes_passed' => $this->scalar(
                'SELECT COUNT(DISTINCT quiz_id) FROM quiz_attempts WHERE user_id = :user_id AND passed = 1',
                $userId
            ),
            'perfect_quiz' => $this->scalar(
                'SELECT COUNT(DISTINCT quiz_id) FROM quiz_attempts WHERE user_id = :user_id AND total > 0 AND score = total',
                $userId
            ),
            'exercises_passed' => $this->scalar(
                "SELECT COUNT(DISTINCT exercise_id) FROM exercise_attempts WHERE user_id = :user_id AND status = 'passed'",
                $userId
            ),
            'exercise_after_failures' => $this->mostFailuresBeforeAPass($userId),
            'paths_completed' => $this->scalar(
                "SELECT COUNT(*) FROM (
                     SELECT p.id,
                            COUNT(l.id) AS lesson_count,
                            SUM(CASE WHEN lp.status = 'completed' THEN 1 ELSE 0 END) AS done_count
                       FROM learning_paths p
                       JOIN lessons l ON l.path_id = p.id AND l.is_published = 1
                       LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :user_id
                      WHERE p.is_published = 1
                      GROUP BY p.id
                 ) t
                 WHERE t.lesson_count > 0 AND t.done_count = t.lesson_count",
                $userId
            ),
        ];
    }

    /** For the "Persistent" badge: the most failed attempts the learner had before first passing an exercise. */
    private function mostFailuresBeforeAPass(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT exercise_id, status FROM exercise_attempts WHERE user_id = :user_id ORDER BY id'
        );
        $stmt->execute(['user_id' => $userId]);

        $failures = [];
        $passed = [];
        $best = 0;

        foreach ($stmt->fetchAll() as $row) {
            $exerciseId = (int) $row['exercise_id'];
            if (isset($passed[$exerciseId])) {
                continue;
            }

            if ($row['status'] === 'passed') {
                $passed[$exerciseId] = true;
                $best = max($best, $failures[$exerciseId] ?? 0);
            } elseif (in_array($row['status'], ['failed', 'error'], true)) {
                $failures[$exerciseId] = ($failures[$exerciseId] ?? 0) + 1;
            }
        }

        return $best;
    }

    private function scalar(string $sql, int $userId): int
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    private function emptyStats(): array
    {
        return ['total_xp' => 0, 'level' => 1, 'current_streak' => 0, 'longest_streak' => 0, 'last_activity_date' => null];
    }
}