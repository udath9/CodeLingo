<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\GamificationRepository;
use CodeLingo\Support\GameConfig;
use CodeLingo\Support\Transaction;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Pays out XP, keeps the streak, awards badges. Everything for one action happens in ONE transaction.
 *
 * An event is an array: type (lesson|quiz|exercise|badge|streak), source_id, xp, label.
 * The XP ledger is the source of truth: an event whose (type, source_id) is already in the
 * ledger is ignored, so XP is never paid twice for the same item.
 */
final class GamificationService
{
    private const TYPES = ['lesson', 'quiz', 'exercise', 'badge', 'streak'];

    public function __construct(private GamificationRepository $repo = new GamificationRepository())
    {
    }

    /** XP for completing a lesson (first completion only; the ledger enforces that). */
    public static function lessonEvent(int $lessonId, int $xpReward): array
    {
        $xp = $xpReward > 0 ? $xpReward : (int) GameConfig::get('lesson_xp_default');

        return ['type' => 'lesson', 'source_id' => $lessonId, 'xp' => $xp, 'label' => 'Lesson completed'];
    }

    /** XP for the first pass of a quiz, with a bonus when that pass is 100%. */
    public static function quizEvent(int $quizId, bool $perfect): array
    {
        $xp = (int) GameConfig::get('quiz_pass_xp') + ($perfect ? (int) GameConfig::get('quiz_perfect_bonus') : 0);

        return [
            'type'      => 'quiz',
            'source_id' => $quizId,
            'xp'        => $xp,
            'label'     => $perfect ? 'Perfect quiz!' : 'Quiz passed',
        ];
    }

        /** XP for the first pass of a coding exercise (the amount already has any hint penalty taken off). */
    public static function exerciseEvent(int $exerciseId, int $xp): array
    {
        return ['type' => 'exercise', 'source_id' => $exerciseId, 'xp' => $xp, 'label' => 'Exercise passed'];
    }

    /**
     * Records the events, awards badges, updates the streak and daily activity, refreshes the stats.
     * Returns a summary the UI can celebrate (XP gained, level up, streak, new badges).
     *
     * @param list<array<string,mixed>> $events
     * @return array<string,mixed>
     */
    public function award(int $userId, array $events, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return Transaction::run(function () use ($userId, $events, $now): array {
            $this->repo->ensureStats($userId);
            $stats = $this->repo->lockStats($userId); // also stops a second award for this learner from running at once

            $stamp = $now->format('Y-m-d H:i:s');
            $today = GamificationRules::localDate($now, $this->repo->userTimezone($userId));
            $xpPerLevel = (int) GameConfig::get('xp_per_level');

            $levelBefore = GamificationRules::levelFor((int) $stats['total_xp'], $xpPerLevel);
            $streakBefore = GamificationRules::displayStreak($stats['last_activity_date'], (int) $stats['current_streak'], $today);

            // 1. Record the events that are new.
            $applied = [];
            foreach ($events as $event) {
                $valid = in_array($event['type'], self::TYPES, true) && (int) $event['xp'] > 0;
                if (!$valid || $this->repo->hasEvent($userId, $event['type'], (int) $event['source_id'])) {
                    continue;
                }

                $this->repo->addEvent($userId, $event['type'], (int) $event['source_id'], (int) $event['xp'], $stamp);
                $applied[] = $event;
            }

            // 2. What the streak becomes if the learner earns XP today.
            $streakIfActive = GamificationRules::nextStreak(
                $stats['last_activity_date'],
                (int) $stats['current_streak'],
                (int) $stats['longest_streak'],
                $today
            );

            // 3. Badges. This runs even when no XP event was new, because a badge can be earned without
            //    new XP (a perfect retake earns "Perfect Score"). The longer streak only counts for streak
            //    badges if XP really is earned today.
            $longestForBadges = $applied === [] ? (int) $stats['longest_streak'] : $streakIfActive['longest'];
            $newBadges = $this->evaluate($userId, $longestForBadges, $stamp, $applied, $xpPerLevel);

            // 4. Nothing was earned at all: change nothing.
            if ($applied === []) {
                return [
                    'xp_gained'      => 0,
                    'events'         => [],
                    'total_xp'       => (int) $stats['total_xp'],
                    'level'          => $levelBefore,
                    'previous_level' => $levelBefore,
                    'leveled_up'     => false,
                    'streak'         => ['current' => $streakBefore, 'longest' => (int) $stats['longest_streak'], 'increased' => false],
                    'new_badges'     => [],
                ];
            }

            // 5. XP was earned today, so today counts for the streak. Badge bonus XP can be the thing that
            //    makes today count, so look for streak badges once more with the longer streak.
            $streak = $streakIfActive;
            if ($streak['longest'] > $longestForBadges) {
                $newBadges = array_merge(
                    $newBadges,
                    $this->evaluate($userId, $streak['longest'], $stamp, $applied, $xpPerLevel)
                );
            }

            // 6. Refresh the daily row and the stats cache from the ledger.
            $totalXp = $this->repo->ledgerTotal($userId);
            $level = GamificationRules::levelFor($totalXp, $xpPerLevel);

            $xpGained = 0;
            $activities = 0;
            $summaryEvents = [];
            foreach ($applied as $event) {
                $xpGained += (int) $event['xp'];
                if ($event['type'] !== 'badge') {
                    $activities++;
                }
                $summaryEvents[] = ['type' => $event['type'], 'label' => (string) ($event['label'] ?? ''), 'xp' => (int) $event['xp']];
            }

            $this->repo->addDailyActivity($userId, $today, $xpGained, $activities);
            $this->repo->saveStats($userId, $totalXp, $level, $streak['current'], $streak['longest'], $streak['last_activity_date']);

            return [
                'xp_gained'      => $xpGained,
                'events'         => $summaryEvents,
                'total_xp'       => $totalXp,
                'level'          => $level,
                'previous_level' => $levelBefore,
                'leveled_up'     => $level > $levelBefore,
                'streak'         => [
                    'current'   => $streak['current'],
                    'longest'   => $streak['longest'],
                    'increased' => $streak['current'] > $streakBefore,
                ],
                'new_badges'     => $newBadges,
            ];
        });
    }

    /**
     * Awards every badge the learner has now earned (the spec's evaluate()).
     * Adds each badge's bonus XP to $applied by reference. Returns the new badges.
     *
     * @param list<array<string,mixed>> $applied
     * @return list<array<string,mixed>>
     */
    private function evaluate(int $userId, int $longestStreak, string $stamp, array &$applied, int $xpPerLevel): array
    {
        $achievements = $this->repo->achievements();
        $earnedIds = array_keys($this->repo->earnedMap($userId));
        $newBadges = [];

        // A badge's bonus XP can lift the learner to a new level, which can earn another badge: repeat.
        for ($round = 0; $round < 5; $round++) {
            $level = GamificationRules::levelFor($this->repo->ledgerTotal($userId), $xpPerLevel);
            $numbers = $this->repo->badgeStats($userId) + ['streak_days' => $longestStreak, 'level' => $level];

            $due = GamificationRules::badgesToAward($numbers, $achievements, $earnedIds);
            if ($due === []) {
                break;
            }

            foreach ($due as $badge) {
                $badgeId = (int) $badge['id'];
                $earnedIds[] = $badgeId;

                if (!$this->repo->addUserAchievement($userId, $badgeId, $stamp)) {
                    continue; // already had it
                }

                $bonus = (int) $badge['xp_bonus'];
                if ($bonus > 0) {
                    $this->repo->addEvent($userId, 'badge', $badgeId, $bonus, $stamp);
                    $applied[] = ['type' => 'badge', 'source_id' => $badgeId, 'xp' => $bonus, 'label' => 'Badge: ' . $badge['name']];
                }

                $newBadges[] = [
                    'id'          => $badgeId,
                    'name'        => $badge['name'],
                    'description' => $badge['description'],
                    'icon'        => $badge['icon'],
                    'xp_bonus'    => $bonus,
                ];
            }
        }

        return $newBadges;
    }
}