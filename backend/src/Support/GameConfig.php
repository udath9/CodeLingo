<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use OutOfBoundsException;

/** Reads values from backend/config/gamification.php. */
final class GameConfig
{
    /** @var array<string,mixed>|null */
    private static ?array $values = null;

    public static function get(string $key): mixed
    {
        self::$values ??= require dirname(__DIR__, 2) . '/config/gamification.php';

        if (!array_key_exists($key, self::$values)) {
            throw new OutOfBoundsException("Unknown gamification setting: $key");
        }

        return self::$values[$key];
    }
}