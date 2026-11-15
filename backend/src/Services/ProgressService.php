<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\GamificationRepository;
use CodeLingo\Repositories\StatsRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\GameConfig;
use DateTimeImmutable;
use DateTimeZone;

/** Builds what the dashboard, the badge page and the leaderboard show. */
final class ProgressService
{
    public function __construct(
        private GamificationRepository $repo = new GamificationRepository(),
        private StatsRepository $stats = new StatsRepository(),
        private LearningService $learning = new LearningService()
    ) {
    }

    /** Everything for the learner dashboard (spec section 5.5). */
    public function dashboard(int $userId): array
    {
        $stats = $this->repo->stats($userId);
        $now = $this->now();
        $today = GamificationRules::localDate($now, $this->repo->userTimezone($userId));
        $xpPerLevel = (int) GameConfig::get('xp_per_level');
        $totalXp = (int) $stats['total_xp'];

        // Streak calendar: the last N days, oldest first.
        $days = (int) GameConfig::get('calendar_days');
        $todayDate = new DateTimeImmutable($today, new DateTimeZone('UTC'));
        $xpByDate = $this->stats->xpByDate($userId, $todayDate->modify('-' . ($days - 1) . ' days')->format('Y-m-d'), $today);

        $calendar = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $todayDate->modify('-' . $i . ' days')->format('Y-m-d');
            $xp = $xpByDate[$date] ?? 0;
            $calendar[] = ['date' => $date, 'xp' => $xp, 'active' => $xp > 0];
        }

        // Paths and the "Continue learning" target.
        $paths = array_map(static fn (array $path): array => $path + [
            'percent' => $path['lesson_count'] > 0 ? (int) round($path['completed_count'] * 100 / $path['lesson_count']) : 0,
        ], $this->learning->listPaths($userId));

        $continue = null;
        if ($paths !== []) {
            $detail = $this->learning->getPath($paths[0]['id'], $userId);
            foreach ($detail['lessons'] as $lesson) {
                if ($lesson['id'] === $detail['next_lesson_id']) {
                    $continue = ['lesson_id' => $lesson['id'], 'title' => $lesson['title'], 'path_title' => $detail['path']['title']];
                }
            }
        }

        // Quizzes and exercises.
        $quizTotals = $this->stats->quizTotals($userId);
        $recent = array_map(static fn (array $row): array => [
            'lesson_id'    => (int) $row['lesson_id'],
            'lesson_title' => $row['lesson_title'],
            'quiz_id'      => (int) $row['quiz_id'],
            'score'        => (int) $row['score'],
            'total'        => (int) $row['total'],
            'percent'      => (float) $row['percent'],
            'passed'       => (int) $row['passed'] === 1,
            'submitted_at' => self::iso((string) $row['submitted_at']),
        ], $this->stats->recentQuizAttempts($userId, (int) GameConfig::get('recent_quiz_attempts')));
        $exerciseTotals = $this->stats->exerciseTotals($userId);

        // Badges: counts and the three most recent.
        $achievements = $this->repo->achievements();
        $earned = $this->repo->earnedMap($userId);
        arsort($earned);
        $byId = [];
        foreach ($achievements as $achievement) {
            $byId[(int) $achievement['id']] = $achievement;
        }
        $recentBadges = [];
        foreach (array_slice($earned, 0, 3, true) as $badgeId => $earnedAt) {
            if (isset($byId[$badgeId])) {
                $recentBadges[] = [
                    'id'        => $badgeId,
                    'name'      => $byId[$badgeId]['name'],
                    'icon'      => $byId[$badgeId]['icon'],
                    'earned_at' => self::iso($earnedAt),
                ];
            }
        }

        return [
            'xp' => [
                'total'         => $totalXp,
                'level'         => GamificationRules::levelFor($totalXp, $xpPerLevel),
                'into_level'    => $totalXp % $xpPerLevel,
                'for_next_level' => $xpPerLevel,
            ],
            'streak' => [
                'current'            => GamificationRules::displayStreak($stats['last_activity_date'], (int) $stats['current_streak'], $today),
                'longest'            => (int) $stats['longest_streak'],
                'active_today'       => $stats['last_activity_date'] !== null && $stats['last_activity_date'] >= $today,
                'last_activity_date' => $stats['last_activity_date'],
            ],
            'calendar'  => $calendar,
            'paths'     => $paths,
            'continue'  => $continue,
            'quizzes'   => ['passed_count' => $quizTotals['passed_count'], 'attempts' => $quizTotals['attempts'], 'recent' => $recent],
            'exercises' => ['passed_count' => $exerciseTotals['passed_count'], 'attempts' => $exerciseTotals['attempts']],
            'badges'    => ['earned_count' => count($earned), 'total_count' => count($achievements), 'recent' => $recentBadges],
        ];
    }

    /** All badges with whether the learner has them and how close they are. */
    public function achievements(int $userId): array
    {
        $stats = $this->repo->stats($userId);
        $numbers = $this->repo->badgeStats($userId) + [
            'streak_days' => (int) $stats['longest_streak'],
            'level'       => GamificationRules::levelFor((int) $stats['total_xp'], (int) GameConfig::get('xp_per_level')),
        ];
        $earned = $this->repo->earnedMap($userId);

        $list = [];
        foreach ($this->repo->achievements() as $achievement) {
            $id = (int) $achievement['id'];
            $target = (int) $achievement['criteria_value'];

            $list[] = [
                'id'          => $id,
                'name'        => $achievement['name'],
                'description' => $achievement['description'],
                'icon'        => $achievement['icon'],
                'xp_bonus'    => (int) $achievement['xp_bonus'],
                'earned'      => isset($earned[$id]),
                'earned_at'   => isset($earned[$id]) ? self::iso($earned[$id]) : null,
                'progress'    => ['current' => min((int) ($numbers[$achievement['criteria_type']] ?? 0), $target), 'target' => $target],
            ];
        }

        return ['achievements' => $list, 'earned_count' => count($earned), 'total_count' => count($list)];
    }

    /**
     * The leaderboard: top learners plus this learner's own rank. Only display name and level are shown.
     * Scope "weekly" starts every Monday 00:00 in the leaderboard timezone; "alltime" counts everything.
     */
    public function leaderboard(int $userId, bool $showOnLeaderboard, string $scope): array
    {
        if (!in_array($scope, ['weekly', 'alltime'], true)) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['scope' => 'Scope must be "weekly" or "alltime".']);
        }

        $since = $scope === 'weekly'
            ? GamificationRules::weekStartUtc($this->now(), (string) GameConfig::get('leaderboard_timezone'))
            : '2000-01-01 00:00:00';

        $rows = array_map(static fn (array $row): array => [
            'user_id'      => (int) $row['id'],
            'display_name' => $row['display_name'],
            'level'        => (int) $row['level'],
            'xp'           => (int) $row['xp'],
        ], $this->stats->leaderboardTop($since, (int) GameConfig::get('leaderboard_size')));

        $entries = [];
        foreach (GamificationRules::withRanks($rows) as $row) {
            $entries[] = [
                'rank'         => $row['rank'],
                'display_name' => $row['display_name'],
                'level'        => $row['level'],
                'xp'           => $row['xp'],
                'is_me'        => $row['user_id'] === $userId,
            ];
        }

        $myXp = $this->stats->xpSince($userId, $since);
        $rank = $showOnLeaderboard && $myXp > 0 ? 1 + $this->stats->countWithMoreXp($since, $myXp) : null;

        return [
            'scope'   => $scope,
            'since'   => self::iso($since),
            'entries' => $entries,
            'me'      => ['rank' => $rank, 'xp' => $myXp, 'hidden' => !$showOnLeaderboard],
        ];
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** A database UTC time string as ISO 8601, which JavaScript can read. */
    private static function iso(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->format('c');
    }
}