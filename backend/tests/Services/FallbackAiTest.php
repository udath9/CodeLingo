<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\FallbackAi;
use CodeLingo\Services\Ai\UnavailableAi;
use PHPUnit\Framework\TestCase;

final class FallbackAiTest extends TestCase
{
    /** A pretend AI. $text = null means "down". */
    private function fake(string $model, ?string $text): AiClientInterface
    {
        return new class ($model, $text) implements AiClientInterface {
            public int $calls = 0;

            public function __construct(private string $name, private ?string $text)
            {
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function model(): string
            {
                return $this->name;
            }

            public function generate(string $systemPrompt, string $userMessage, array $options = []): array
            {
                $this->calls++;
                if ($this->text === null) {
                    throw new AiUnavailableException('down');
                }

                return ['text' => $this->text, 'input_tokens' => 1, 'output_tokens' => 2];
            }
        };
    }

    public function testTheMainAiIsUsedWhenItWorks(): void
    {
        $main = $this->fake('main', 'from main');
        $backup = $this->fake('backup', 'from backup');
        $ai = new FallbackAi($main, $backup);

        $this->assertSame('from main', $ai->generate('s', 'u')['text']);
        $this->assertSame('main', $ai->model());
        $this->assertSame(0, $backup->calls);
    }

    public function testTheBackupTakesOverWhenTheMainAiIsDown(): void
    {
        $ai = new FallbackAi($this->fake('main', null), $this->fake('backup', 'from backup'));

        $this->assertSame('from backup', $ai->generate('s', 'u')['text']);
        $this->assertSame('backup', $ai->model()); // the log shows who really answered
    }

    public function testWhenBothAreDownTheErrorGoesUp(): void
    {
        $ai = new FallbackAi($this->fake('main', null), $this->fake('backup', null));

        $this->expectException(AiUnavailableException::class);

        $ai->generate('s', 'u');
    }

    public function testItIsConfiguredIfEitherOneIs(): void
    {
        $this->assertTrue((new FallbackAi(new UnavailableAi('x'), $this->fake('b', 'ok')))->isConfigured());
        $this->assertFalse((new FallbackAi(new UnavailableAi('x'), new UnavailableAi('y')))->isConfigured());
    }
}