<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\HintService;
use PHPUnit\Framework\TestCase;

final class HintCacheKeyTest extends TestCase
{
    public function testSameRequestGivesTheSameKey(): void
    {
        $this->assertSame(
            HintService::cacheKey(1, 2, 'int x = 1;', [5, 6]),
            HintService::cacheKey(1, 2, 'int x = 1;', [5, 6])
        );
    }

    public function testWhitespaceAndIndentationDoNotMatter(): void
    {
        $this->assertSame(
            HintService::cacheKey(1, 1, "class Main {\n    int x = 1;\n}", [3]),
            HintService::cacheKey(1, 1, "class Main {\r\n\tint   x = 1;\r\n}\r\n", [3])
        );
    }

    public function testTheOrderOfFailingTestsDoesNotMatter(): void
    {
        $this->assertSame(HintService::cacheKey(1, 1, 'x', [3, 1, 2]), HintService::cacheKey(1, 1, 'x', [1, 2, 3]));
    }

    public function testAnyRealDifferenceChangesTheKey(): void
    {
        $base = HintService::cacheKey(1, 1, 'int x = 1;', [3]);

        $this->assertNotSame($base, HintService::cacheKey(2, 1, 'int x = 1;', [3])); // other exercise
        $this->assertNotSame($base, HintService::cacheKey(1, 2, 'int x = 1;', [3])); // other level
        $this->assertNotSame($base, HintService::cacheKey(1, 1, 'int x = 2;', [3])); // other code
        $this->assertNotSame($base, HintService::cacheKey(1, 1, 'int x = 1;', [3, 4])); // other failing tests
    }
}