<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use Dotenv\Dotenv;

/**
 * Reads settings from backend/.env (using phpdotenv).
 * Secrets live in .env only, never in PHP files.
 */
final class Config
{
    /** Load .env and make sure the required settings exist. */
    public static function load(string $backendDir): void
    {
        $dotenv = Dotenv::createImmutable($backendDir);
        $dotenv->load();
        $dotenv->required(['APP_ENV', 'APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'])->notEmpty();
    }

    /** Get one setting, or the default if it is missing. */
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /** True unless APP_ENV is something other than "production". */
    public static function isProduction(): bool
    {
        return strtolower((string) self::get('APP_ENV', 'production')) === 'production';
    }
}