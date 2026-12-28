<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\TestGenPrompt;
use PHPUnit\Framework\TestCase;

final class TestGenPromptTest extends TestCase
{
    public function testSystemPromptForbidsExpectedOutputsAndTreatsTagsAsData(): void
    {
        $sys = TestGenPrompt::systemPrompt();

        $this->assertStringContainsString('Do NOT provide expected outputs', $sys);
        $this->assertStringContainsString('data', $sys);
        $this->assertStringContainsString('JSON', $sys);
    }

    public function testUserMessageWrapsAllBlocks(): void
    {
        $msg = TestGenPrompt::userMessage(
            'Double It',
            'Read n and print n * 2.',
            'public class Main {}',
            5,
            'Single integer on one line.',
            ['10', '0']
        );

        $this->assertStringContainsString('<count>5</count>', $msg);
        $this->assertStringContainsString('<problem>', $msg);
        $this->assertStringContainsString('<reference_solution>', $msg);
        $this->assertStringContainsString('<io_format>', $msg);
        $this->assertStringContainsString('<existing_inputs>', $msg);
        $this->assertStringContainsString('"10"', $msg);
    }
}