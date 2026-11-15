<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use Throwable;

/** Runs a piece of work as ONE database transaction: all of it is saved, or none of it. */
final class Transaction
{
    private static int $depth = 0;

    public static function run(callable $work): mixed
    {
        // Already inside a transaction: simply join it.
        if (self::$depth > 0) {
            return $work();
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        self::$depth = 1;

        try {
            $result = $work();
            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            self::$depth = 0;
        }
    }
}