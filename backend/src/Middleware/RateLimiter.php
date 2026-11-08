<?php

declare(strict_types=1);

namespace CodeLingo\Middleware;

use CodeLingo\Repositories\RateLimitRepository;

/**
 * Counts "hits" per bucket in the database.
 * Example bucket: "login:" + hash(email + ip).
 */
final class RateLimiter
{
    public function __construct(private RateLimitRepository $repo = new RateLimitRepository())
    {
    }

    /** True if the bucket already has $max or more hits within the last $windowSeconds. */
    public function tooMany(string $bucket, int $max, int $windowSeconds): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - $windowSeconds);

        return $this->repo->countSince($bucket, $since) >= $max;
    }

    public function hit(string $bucket): void
    {
        $this->repo->add($bucket, gmdate('Y-m-d H:i:s'));

        // Now and then, tidy up rows older than a day so the table stays small.
        if (random_int(1, 50) === 1) {
            $this->repo->purgeBefore(gmdate('Y-m-d H:i:s', time() - 86400));
        }
    }

    public function clear(string $bucket): void
    {
        $this->repo->clear($bucket);
    }
}