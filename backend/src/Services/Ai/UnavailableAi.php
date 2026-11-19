<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

/** Used when no API key is configured, so the app starts normally and hints answer politely. */
final class UnavailableAi implements AiClientInterface
{
    public function __construct(private string $reason)
    {
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function model(): string
    {
        return 'none';
    }

    public function generate(string $systemPrompt, string $userMessage, array $options = []): array
    {
        throw new AiUnavailableException($this->reason);
    }
}