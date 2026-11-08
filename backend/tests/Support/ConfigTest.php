<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_ENV['CL_TEST_KEY'], $_ENV['APP_ENV']);
    }

    public function testGetReturnsValueFromEnvironment(): void
    {
        $_ENV['CL_TEST_KEY'] = 'hello';
        $this->assertSame('hello', Config::get('CL_TEST_KEY'));
    }

    public function testGetReturnsDefaultWhenMissing(): void
    {
        $this->assertSame('fallback', Config::get('CL_TEST_KEY', 'fallback'));
    }

    public function testIsProductionOnlyWhenAppEnvIsProduction(): void
    {
        $_ENV['APP_ENV'] = 'development';
        $this->assertFalse(Config::isProduction());

        $_ENV['APP_ENV'] = 'production';
        $this->assertTrue(Config::isProduction());
    }
}