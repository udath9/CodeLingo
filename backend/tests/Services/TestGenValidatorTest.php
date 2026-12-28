<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\TestGenValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TestGenValidatorTest extends TestCase
{
    public function testParsesFencedJsonAndStripsUnexpectedExpectedOutput(): void
    {
        $fence = str_repeat('`', 3);
        $raw =$fence . "json\n"
            . "[\n"
            . '  {"stdin": "10", "category": "typical", "reason": "Normal positive input.", "expected_stdout": "9999"},' . "\n"
            . '  {"stdin": "0", "category": "BOUNDARY", "reason": "Zero boundary."}' . "\n"
            . "]\n"
            . $fence;

        $parsed = TestGenValidator::parse($raw);

        $this->assertCount(2,$parsed['cases']);
        $this->assertSame('10',$parsed['cases'][0]['stdin']);
        $this->assertSame('typical',$parsed['cases'][0]['category']);
        $this->assertArrayNotHasKey('expected_stdout',$parsed['cases'][0]);
        $this->assertSame('boundary',$parsed['cases'][1]['category']);
    }

    public function testDeduplicatesAgainstExistingAndWithinBatch(): void
    {
        $raw = json_encode([
            ['stdin' => "5\r\n", 'category' => 'typical', 'reason' => 'Already exists.'],
            ['stdin' => '7', 'category' => 'typical', 'reason' => 'New input.'],
            ['stdin' => '7', 'category' => 'edge', 'reason' => 'Duplicate in same batch.'],
        ]);

        $parsed = TestGenValidator::parse((string)$raw, ["5\n"]);

        $this->assertCount(1,$parsed['cases']);
        $this->assertSame('7',$parsed['cases'][0]['stdin']);
        $this->assertSame(2,$parsed['skipped_duplicates']);
    }

    public function testSkipsOversizedStdinAndBadCategory(): void
    {
        $raw = json_encode([
            ['stdin' => str_repeat('a', 1025), 'category' => 'edge', 'reason' => 'Too big.'],
            ['stdin' => '1', 'category' => 'weird', 'reason' => 'Invalid category.'],
            ['stdin' => '2', 'category' => 'tricky', 'reason' => 'Valid case.'],
        ]);

        $parsed = TestGenValidator::parse((string)$raw);

        $this->assertCount(1,$parsed['cases']);
        $this->assertSame('2',$parsed['cases'][0]['stdin']);
        $this->assertSame(2,$parsed['skipped_invalid']);
    }

    public function testThrowsOnMalformedJson(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TestGenValidator::parse('not json at all');
    }

    public function testThrowsWhenAllEntriesAreInvalid(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TestGenValidator::parse('[{"wrong": true}]');
    }
}