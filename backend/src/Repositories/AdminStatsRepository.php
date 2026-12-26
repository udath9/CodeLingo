<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** Read-only summary queries for GET /api/admin/stats. */
final class AdminStatsRepository
{
    public function userCounts(string $weekStartDate): array
    {
        $pdo = Database::connection();

        $row = $pdo->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(role = 'learner'), 0) AS learners,
                    COALESCE(SUM(role = 'instructor'), 0) AS instructors,
                    COALESCE(SUM(role = 'admin'), 0) AS admins,
                    COALESCE(SUM(status = 'active'), 0) AS active_users,
                    COALESCE(SUM(status = 'suspended'), 0) AS suspended_users
               FROM users
              WHERE deleted_at IS NULL"
        )->fetch();

        $activeStmt = $pdo->prepare(
            'SELECT COUNT(DISTINCT da.user_id)
               FROM daily_activity da
               JOIN users u ON u.id = da.user_id AND u.deleted_at IS NULL
              WHERE da.activity_date >= :week_start'
        );
        $activeStmt->execute(['week_start' => $weekStartDate]);

        return [
            'total'            => (int) ($row['total'] ?? 0),
            'learners'         => (int) ($row['learners'] ?? 0),
            'instructors'      => (int) ($row['instructors'] ?? 0),
            'admins'           => (int) ($row['admins'] ?? 0),
            'active'           => (int) ($row['active_users'] ?? 0),
            'suspended'        => (int) ($row['suspended_users'] ?? 0),
            'active_this_week' => (int) $activeStmt->fetchColumn(),
        ];
    }

    public function learningCounts(): array
    {
        $pdo = Database::connection();

        return [
            'paths_published'     => (int) $pdo->query('SELECT COUNT(*) FROM learning_paths WHERE is_published = 1')->fetchColumn(),
            'lessons_published'   => (int) $pdo->query('SELECT COUNT(*) FROM lessons WHERE is_published = 1')->fetchColumn(),
            'quizzes_total'       => (int) $pdo->query('SELECT COUNT(*) FROM quizzes')->fetchColumn(),
            'exercises_published' => (int) $pdo->query('SELECT COUNT(*) FROM coding_exercises WHERE is_published = 1')->fetchColumn(),
            'lessons_completed'   => (int) $pdo->query("SELECT COUNT(*) FROM lesson_progress WHERE status = 'completed'")->fetchColumn(),
            'quizzes_passed'      => (int) $pdo->query('SELECT COUNT(*) FROM quiz_attempts WHERE passed = 1')->fetchColumn(),
            'exercises_passed'    => (int) $pdo->query("SELECT COUNT(*) FROM exercise_attempts WHERE status = 'passed'")->fetchColumn(),
            'achievements_total'  => (int) $pdo->query('SELECT COUNT(*) FROM achievements')->fetchColumn(),
        ];
    }

    public function aiCounts(string $monthStartUtc): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS total_calls,
                    COALESCE(SUM(created_at >= :month_start), 0) AS calls_this_month,
                    COALESCE(SUM(input_tokens), 0) AS input_tokens,
                    COALESCE(SUM(output_tokens), 0) AS output_tokens
               FROM ai_interactions'
        );
        $stmt->execute(['month_start' => $monthStartUtc]);
        $row = $stmt->fetch();

        return [
            'total_calls'      => (int) ($row['total_calls'] ?? 0),
            'calls_this_month' => (int) ($row['calls_this_month'] ?? 0),
            'input_tokens'     => (int) ($row['input_tokens'] ?? 0),
            'output_tokens'    => (int) ($row['output_tokens'] ?? 0),
        ];
    }
}