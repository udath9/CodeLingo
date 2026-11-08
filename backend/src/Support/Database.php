<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use PDO;

/**
 * One shared PDO connection for the whole request.
 * Only Repositories should call this; they hold all the SQL.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Config::get('DB_HOST', '127.0.0.1'),
                Config::get('DB_PORT', '3306'),
                Config::get('DB_NAME')
            );

            $pdo = new PDO($dsn, Config::get('DB_USER'), Config::get('DB_PASS'), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows as arrays
                PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements
            ]);

            // Store and read all times in UTC (we convert to a learner's timezone in PHP).
            $pdo->exec("SET time_zone = '+00:00'");

            self::$pdo = $pdo;
        }

        return self::$pdo;
    }
}