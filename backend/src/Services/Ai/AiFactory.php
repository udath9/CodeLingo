<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use CodeLingo\Support\Config;

/** Builds the AI from backend/.env: Gemini, OpenRouter, or both (one as the backup). */
final class AiFactory
{
    public static function make(): AiClientInterface
    {
        $gemini = self::gemini();
        $router = self::openRouter();

        $routerFirst = strtolower(trim((string) Config::get('AI_PRIMARY', 'gemini'))) === 'openrouter';
        [$primary, $backup] = $routerFirst ? [$router, $gemini] : [$gemini, $router];

        if ($primary !== null && $backup !== null) {
            return new FallbackAi($primary, $backup);
        }

        return $primary ?? $backup ?? new UnavailableAi(
            'No AI is set up in backend/.env (GEMINI_API_KEY, or OPENROUTER_API_KEY and OPENROUTER_MODEL)'
        );
    }

    public static function gemini(): ?GeminiClient
    {
        $key = trim((string) Config::get('GEMINI_API_KEY', ''));
        if ($key === '') {
            return null;
        }

        $model = trim((string) Config::get('AI_MODEL_FAST', '')) ?: 'gemini-3.5-flash-lite';

        return new GeminiClient($key, $model, null, self::timeout());
    }

    public static function openRouter(): ?OpenRouterClient
    {
        $key = trim((string) Config::get('OPENROUTER_API_KEY', ''));
        $model = trim((string) Config::get('OPENROUTER_MODEL', ''));
        if ($key === '' || $model === '') {
            return null;
        }

        return new OpenRouterClient($key, $model, null, self::timeout(), (string) Config::get('APP_URL', ''));
    }

    /** How long to wait for the AI, in seconds (5 to 60). With a backup configured, 12 is a good value. */
    private static function timeout(): int
    {
        $seconds = (int) (Config::get('AI_TIMEOUT_SECONDS') ?: 20);

        return max(5, min(60, $seconds));
    }
}