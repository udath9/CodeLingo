<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\OutputComparator;
use PHPUnit\Framework\TestCase;

final class OutputComparatorTest extends TestCase
{
    public function testTrimModeIgnoresLineEndingsAndTrailingWhitespace(): void
    {
        $this->assertTrue(OutputComparator::matches('30', "30\n", 'trim'));
        $this->assertTrue(OutputComparator::matches("a\nb", "a  \r\nb\r\n\r\n", 'trim'));
        $this->assertFalse(OutputComparator::matches('30', ' 30', 'trim'));
        $this->assertFalse(OutputComparator::matches("a\nb", 'a b', 'trim'));
        $this->assertFalse(OutputComparator::matches('Hello, Sam!', 'hello, sam!', 'trim'));
    }

    public function testTrimIsTheDefaultForUnknownModes(): void
    {
        $this->assertTrue(OutputComparator::matches('a', "a\n", 'whatever'));
    }

    public function testExactModeIsByteForByte(): void
    {
        $this->assertTrue(OutputComparator::matches("a\n", "a\n", 'exact'));
        $this->assertFalse(OutputComparator::matches('a', "a\n", 'exact'));
    }

    public function testTokensModeIgnoresAllWhitespaceDifferences(): void
    {
        $this->assertTrue(OutputComparator::matches('3 9 2', "3\n9\n2\n", 'tokens'));
        $this->assertTrue(OutputComparator::matches('', "  \n", 'tokens'));
        $this->assertFalse(OutputComparator::matches('3 9 2', '3 9', 'tokens'));
    }

    public function testFloatToleranceModeAllowsTinyDifferences(): void
    {
        $this->assertTrue(OutputComparator::matches('3.14159', '3.141590001', 'float_tol'));
        $this->assertTrue(OutputComparator::matches('x 1.0', "x 1\n", 'float_tol'));
        $this->assertFalse(OutputComparator::matches('3.14', '3.15', 'float_tol'));
        $this->assertFalse(OutputComparator::matches('x', 'y', 'float_tol'));
        $this->assertFalse(OutputComparator::matches('1 2', '1', 'float_tol'));
    }
}