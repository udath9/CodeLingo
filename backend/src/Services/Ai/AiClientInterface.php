<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

/** Anything that can write text for us. Today that is Google Gemini; the rest of the app does not care. */
interface AiClientInterface
{
    /** False when no AI is set up (no API key), so callers can answer politely without trying. */
    public function isConfigured(): bool;

    public function model(): string;

    /**
     * @param array{thinking?: string, max_output_tokens?: int} $options
     * @return array{text: string, input_tokens: int, output_tokens: int}
     *
     * @throws AiUnavailableException when the AI cannot be used right now (busy, down, refused)
     */
    public function generate(string $systemPrompt, string $userMessage, array $options = []): array;
}