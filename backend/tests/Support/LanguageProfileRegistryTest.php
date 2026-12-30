<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\LanguageProfileRegistry;
use PHPUnit\Framework\TestCase;

final class LanguageProfileRegistryTest extends TestCase
{
    public function testJavaProfileProvidesMainClassAndScannerRules(): void
    {
        $profile = LanguageProfileRegistry::forSlug('java');

        $this->assertSame('java',$profile['slug']);
        $this->assertSame('Java',$profile['display_name']);
        $this->assertSame('java',$profile['code_fence']);
        $this->assertStringContainsString('public class named Main',$profile['entry_rules']);
        $this->assertStringContainsString('public class Main',$profile['starter_template']);
        $this->assertStringContainsString('Scanner',$profile['starter_template']);
    }

    public function testAliasesResolveToCanonicalProfiles(): void
    {
        $py = LanguageProfileRegistry::forSlug('python3', 'Python 3');
        $cpp = LanguageProfileRegistry::forSlug('C++');$js = LanguageProfileRegistry::forSlug('nodejs');

        $this->assertSame('python',$py['slug']);
        $this->assertSame('Python 3',$py['display_name']);
        $this->assertSame('python',$py['code_fence']);

        $this->assertSame('cpp',$cpp['slug']);
        $this->assertSame('javascript',$js['slug']);
    }

    public function testUnknownFutureLanguageFallsBackCleanly(): void
    {
        $rust = LanguageProfileRegistry::forSlug('rust', 'Rust');

        $this->assertSame('rust',$rust['slug']);
        $this->assertSame('Rust',$rust['display_name']);
        $this->assertSame('rust',$rust['code_fence']);
        $this->assertStringContainsString('Rust',$rust['entry_rules']);
        $this->assertGreaterThanOrEqual(1000,$rust['default_time_limit_ms']);
    }

    public function testDifficultyGuidanceCoversAllLevels(): void
    {
        $beginner = LanguageProfileRegistry::difficultyGuidance('beginner');
        $intermediate = LanguageProfileRegistry::difficultyGuidance('intermediate');$advanced = LanguageProfileRegistry::difficultyGuidance('advanced');

        $this->assertStringContainsString('beginner', strtolower($beginner));
        $this->assertStringContainsString('intermediate', strtolower($intermediate));
        $this->assertStringContainsString('advanced', strtolower($advanced));
    }
}