<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\ExerciseContentParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExerciseContentParserTest extends TestCase
{
    private function doc(int $visible, int $hidden, string $extraHeader = '', bool $withStarter = true): string
    {
        $md = "---\ntitle: Demo\nxp: 30\ndifficulty: medium\n{$extraHeader}---\n\n"
            . "### Task\nDo it.\n```text\nexample\n```\n## Notes\nMore text.\n\n";

        if ($withStarter) {
            $md .= "## starter\n```java\nclass Main {}\n```\n\n";
        }
        $md .= "## reference\n```java\nclass Main { /* ref */ }\n```\n\n";

        for ($i = 1; $i <= $visible; $i++) {
            $md .= "## test visible\n```stdin\n$i\n```\n```expected\n$i\n```\n\n";
        }
        for ($i = 1; $i <= $hidden; $i++) {
            $md .= "## test hidden boundary\n```stdin\n\n```\n```expected\nh$i\n```\n\n";
        }

        return $md;
    }

    public function testParsesAWholeExercise(): void
    {
        $exercise = ExerciseContentParser::parse($this->doc(2, 3));

        $this->assertSame('Demo', $exercise['title']);
        $this->assertSame(30, $exercise['xp']);
        $this->assertSame('medium', $exercise['difficulty']);
        $this->assertSame(5000, $exercise['time_limit_ms']);
        $this->assertSame('class Main {}', $exercise['starter_code']);
        $this->assertSame('class Main { /* ref */ }', $exercise['reference_solution']);
        $this->assertNull($exercise['constraints']);
        $this->assertCount(5, $exercise['tests']);
    }

    public function testInstructionsKeepTheirOwnCodeBlocksAndOtherHeadings(): void
    {
        $exercise = ExerciseContentParser::parse($this->doc(2, 3));

        $this->assertStringContainsString("```text\nexample\n```", $exercise['instructions_md']);
        $this->assertStringContainsString('## Notes', $exercise['instructions_md']);
        $this->assertStringNotContainsString('class Main', $exercise['instructions_md']);
    }

    public function testTestsKeepTheirVisibilityCategoryAndText(): void
    {
        $tests = ExerciseContentParser::parse($this->doc(2, 3))['tests'];

        $this->assertTrue($tests[0]['visible']);
        $this->assertNull($tests[0]['category']);
        $this->assertSame('1', $tests[0]['stdin']);
        $this->assertSame('1', $tests[0]['expected']);
        $this->assertSame('trim', $tests[0]['compare']);

        $this->assertFalse($tests[2]['visible']);
        $this->assertSame('boundary', $tests[2]['category']);
        $this->assertSame('', $tests[2]['stdin']);
        $this->assertSame('h1', $tests[2]['expected']);
    }

    public function testConstraintsAreParsed(): void
    {
        $exercise = ExerciseContentParser::parse($this->doc(2, 3, "must_not_use: Math.max, Collections.max\n"));

        $this->assertSame(['must_use' => [], 'must_not_use' => ['Math.max', 'Collections.max']], $exercise['constraints']);
    }

    public function testNeedsAtLeastFiveTests(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse($this->doc(1, 3));
    }

    public function testNeedsAtLeastTwoHiddenTests(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse($this->doc(4, 1));
    }

    public function testNeedsAStarterSection(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse($this->doc(2, 3, '', false));
    }

    public function testRejectsAnUnknownCategory(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse(str_replace('boundary', 'weird', $this->doc(2, 3)));
    }

    public function testRejectsATestWithoutAnExpectedBlock(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse($this->doc(2, 3) . "## test hidden edge\n```stdin\n5\n```\n");
    }

    public function testRejectsAMissingHeader(): void
    {
        $this->expectException(RuntimeException::class);

        ExerciseContentParser::parse("### Task\nNo header here.\n");
    }
}