<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** Storage for the RateLimiter. Times are UTC strings like 2026-11-08 14:30:00. */
final class RateLimitRepository
{
    public function countSince(string $bucket, string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = :bucket AND hit_at > :since'
        );
        $stmt->execute(['bucket' => $bucket, 'since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    public function add(string $bucket, string $atUtc): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO rate_limits (bucket, hit_at) VALUES (:bucket, :hit_at)'
        );
        $stmt->execute(['bucket' => $bucket, 'hit_at' => $atUtc]);
    }

    public function clear(string $bucket): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM rate_limits WHERE bucket = :bucket');
        $stmt->execute(['bucket' => $bucket]);
    }

    public function purgeBefore(string $beforeUtc): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM rate_limits WHERE hit_at < :before');
        $stmt->execute(['before' => $beforeUtc]);
    }
}