<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\GamificationRules;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class GamificationRulesTest extends TestCase
{
    private function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function testLevelBoundaries(): void
    {
        $this->assertSame(1, GamificationRules::levelFor(0));
        $this->assertSame(1, GamificationRules::levelFor(99));
        $this->assertSame(2, GamificationRules::levelFor(100));
        $this->assertSame(3, GamificationRules::levelFor(250));
        $this->assertSame(1, GamificationRules::levelFor(-5));
        $this->assertSame(6, GamificationRules::levelFor(250, 50));
    }

    public function testFirstEverActivityStartsTheStreakAtOne(): void
    {
        $this->assertSame(
            ['current' => 1, 'longest' => 1, 'last_activity_date' => '2026-11-08'],
            GamificationRules::nextStreak(null, 0, 0, '2026-11-08')
        );
    }

    public function testSecondActivityOnTheSameDayChangesNothing(): void
    {
        $this->assertSame(
            ['current' => 4, 'longest' => 6, 'last_activity_date' => '2026-11-08'],
            GamificationRules::nextStreak('2026-11-08', 4, 6, '2026-11-08')
        );
    }

    public function testActivityTheDayAfterContinuesTheStreak(): void
    {
        $this->assertSame(
            ['current' => 4, 'longest' => 4, 'last_activity_date' => '2026-11-08'],
            GamificationRules::nextStreak('2026-11-07', 3, 3, '2026-11-08')
        );

        // across a month boundary
        $this->assertSame(
            ['current' => 3, 'longest' => 3, 'last_activity_date' => '2026-11-01'],
            GamificationRules::nextStreak('2026-10-31', 2, 2, '2026-11-01')
        );
    }

    public function testAMissedDayResetsTheStreakButKeepsTheLongest(): void
    {
        $this->assertSame(
            ['current' => 1, 'longest' => 9, 'last_activity_date' => '2026-11-08'],
            GamificationRules::nextStreak('2026-11-05', 4, 9, '2026-11-08')
        );
    }

    public function testALastDateInTheFutureChangesNothing(): void
    {
        // happens if a learner changes timezone
        $this->assertSame(
            ['current' => 3, 'longest' => 3, 'last_activity_date' => '2026-11-10'],
            GamificationRules::nextStreak('2026-11-10', 3, 3, '2026-11-08')
        );
    }

    public function testDisplayStreakIsZeroOnceItIsBroken(): void
    {
        $this->assertSame(4, GamificationRules::displayStreak('2026-11-08', 4, '2026-11-08'));
        $this->assertSame(4, GamificationRules::displayStreak('2026-11-07', 4, '2026-11-08'));
        $this->assertSame(0, GamificationRules::displayStreak('2026-11-06', 4, '2026-11-08'));
        $this->assertSame(0, GamificationRules::displayStreak(null, 0, '2026-11-08'));
    }

    public function testLocalDateUsesTheLearnersTimezone(): void
    {
        // Colombo is UTC+5:30, so the day changes at 18:30 UTC.
        $this->assertSame('2026-11-08', GamificationRules::localDate($this->utc('2026-11-08 18:29:00'), 'Asia/Colombo'));
        $this->assertSame('2026-11-09', GamificationRules::localDate($this->utc('2026-11-08 18:30:00'), 'Asia/Colombo'));
        $this->assertSame('2026-11-08', GamificationRules::localDate($this->utc('2026-11-08 23:59:00'), 'UTC'));
    }

    public function testAnUnknownTimezoneFallsBackToColombo(): void
    {
        $this->assertSame('2026-11-09', GamificationRules::localDate($this->utc('2026-11-08 18:30:00'), 'Not/AZone'));
    }

    public function testBadgesToAward(): void
    {
        $achievements = [
            ['id' => 1, 'criteria_type' => 'lessons_completed', 'criteria_value' => 1],
            ['id' => 2, 'criteria_type' => 'streak_days', 'criteria_value' => 3],
            ['id' => 3, 'criteria_type' => 'level', 'criteria_value' => 5],
            ['id' => 4, 'criteria_type' => 'something_unknown', 'criteria_value' => 1],
        ];
        $stats = ['lessons_completed' => 2, 'streak_days' => 3, 'level' => 4];

        $this->assertSame([1, 2], array_column(GamificationRules::badgesToAward($stats, $achievements, []), 'id'));
        $this->assertSame([2], array_column(GamificationRules::badgesToAward($stats, $achievements, [1]), 'id'));
        $this->assertSame([], GamificationRules::badgesToAward($stats, $achievements, [1, 2]));
    }

    public function testWeekStartIsMondayMidnightInColombo(): void
    {
        // Sunday 15:30 in Colombo: the week began on Monday 2 Nov, 00:00 Colombo = 1 Nov 18:30 UTC
        $this->assertSame('2026-11-01 18:30:00', GamificationRules::weekStartUtc($this->utc('2026-11-08 10:00:00'), 'Asia/Colombo'));

        // Wednesday
        $this->assertSame('2026-11-01 18:30:00', GamificationRules::weekStartUtc($this->utc('2026-11-04 03:00:00'), 'Asia/Colombo'));

        // Monday 00:30 in Colombo is already the NEW week (it is still Sunday in UTC)
        $this->assertSame('2026-11-08 18:30:00', GamificationRules::weekStartUtc($this->utc('2026-11-08 19:00:00'), 'Asia/Colombo'));
    }

    public function testEqualXpSharesARank(): void
    {
        $ranked = GamificationRules::withRanks([
            ['xp' => 50],
            ['xp' => 40],
            ['xp' => 40],
            ['xp' => 10],
        ]);

        $this->assertSame([1, 2, 2, 4], array_column($ranked, 'rank'));
    }
}