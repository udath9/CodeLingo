<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/** The pure rules of gamification (no database), so they are easy to unit test. */
final class GamificationRules
{
    /** Level = floor(total XP / XP per level) + 1. */
    public static function levelFor(int $totalXp, int $xpPerLevel = 100): int
    {
        return intdiv(max(0, $totalXp), $xpPerLevel) + 1;
    }

    /** The date (Y-m-d) it is right now in the learner's timezone. Unknown timezones use the fallback. */
    public static function localDate(DateTimeImmutable $now, string $timezone, string $fallback = 'Asia/Colombo'): string
    {
        return $now->setTimezone(self::zone($timezone, $fallback))->format('Y-m-d');
    }

    /**
     * The streak after earning XP on $today.
     * Last active yesterday: +1. Already counted today: no change. Anything older: start again at 1.
     *
     * @return array{current: int, longest: int, last_activity_date: string}
     */
    public static function nextStreak(?string $lastDate, int $current, int $longest, string $today): array
    {
        if ($lastDate !== null && $lastDate >= $today) {
            return ['current' => $current, 'longest' => $longest, 'last_activity_date' => $lastDate];
        }

        $new = $lastDate === self::previousDay($today) ? $current + 1 : 1;

        return ['current' => $new, 'longest' => max($longest, $new), 'last_activity_date' => $today];
    }

    /** The streak to SHOW: a streak that was not continued yesterday or today is already broken (0). */
    public static function displayStreak(?string $lastDate, int $current, string $today): int
    {
        if ($lastDate === null) {
            return 0;
        }

        return $lastDate >= self::previousDay($today) ? $current : 0;
    }

    /**
     * Badges the learner has now earned but does not have yet.
     * A badge is due when the learner's number for its criteria_type reaches its criteria_value.
     *
     * @param array<string,int>         $stats        e.g. ['lessons_completed' => 2, 'level' => 3]
     * @param list<array<string,mixed>> $achievements rows with id, criteria_type, criteria_value
     * @param list<int>                 $earnedIds
     * @return list<array<string,mixed>>
     */
    public static function badgesToAward(array $stats, array $achievements, array $earnedIds): array
    {
        $due = [];

        foreach ($achievements as $achievement) {
            if (in_array((int) $achievement['id'], $earnedIds, true)) {
                continue;
            }

            $current = $stats[$achievement['criteria_type']] ?? null;
            if ($current === null) {
                continue; // a criteria type we do not know yet
            }

            if ($current >= (int) $achievement['criteria_value']) {
                $due[] = $achievement;
            }
        }

        return $due;
    }

    /** When the current week began (Monday 00:00 in $timezone), as a UTC time string for the database. */
    public static function weekStartUtc(DateTimeImmutable $now, string $timezone, string $fallback = 'Asia/Colombo'): string
    {
        $local = $now->setTimezone(self::zone($timezone, $fallback));
        $daysSinceMonday = (int) $local->format('N') - 1; // Monday = 1 ... Sunday = 7
        $monday = $local->setTime(0, 0, 0)->modify('-' . $daysSinceMonday . ' days');

        return $monday->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Adds a rank to rows already sorted by XP (highest first). Equal XP shares a rank: 1, 2, 2, 4.
     *
     * @param list<array<string,mixed>> $rows each with an int 'xp'
     * @return list<array<string,mixed>>
     */
    public static function withRanks(array $rows): array
    {
        $previousXp = null;
        $previousRank = 0;

        foreach ($rows as $i => $row) {
            $xp = (int) $row['xp'];
            $rank = $previousXp !== null && $xp === $previousXp ? $previousRank : $i + 1;

            $rows[$i]['rank'] = $rank;
            $previousXp = $xp;
            $previousRank = $rank;
        }

        return $rows;
    }

    private static function previousDay(string $date): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    }

    private static function zone(string $timezone, string $fallback): DateTimeZone
    {
        try {
            return new DateTimeZone($timezone);
        } catch (Exception) {
            return new DateTimeZone($fallback);
        }
    }
}