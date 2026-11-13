<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\LessonStatusCalculator;
use PHPUnit\Framework\TestCase;

final class LessonStatusCalculatorTest extends TestCase
{
    public function testFirstLessonIsAvailableAndTheRestAreLocked(): void
    {
        $result = LessonStatusCalculator::annotate([
            ['completed' => 0],
            ['completed' => null],
            ['completed' => 0],
        ]);

        $this->assertSame(['available', 'locked', 'locked'], array_column($result, 'status'));
    }

    public function testCompletingALessonUnlocksOnlyTheNextOne(): void
    {
        $result = LessonStatusCalculator::annotate([
            ['completed' => 1],
            ['completed' => 0],
            ['completed' => 0],
            ['completed' => 0],
        ]);

        $this->assertSame(['completed', 'available', 'locked', 'locked'], array_column($result, 'status'));
    }

    public function testAllLessonsCompleted(): void
    {
        $result = LessonStatusCalculator::annotate([['completed' => 1], ['completed' => 1]]);

        $this->assertSame(['completed', 'completed'], array_column($result, 'status'));
    }

    public function testNoLessonsGivesAnEmptyList(): void
    {
        $this->assertSame([], LessonStatusCalculator::annotate([]));
    }
}