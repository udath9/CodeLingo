<?php

declare(strict_types=1);

namespace CodeLingo\Services\Judge;

/** Used when no code checker is configured, so the app still starts and answers politely. */
final class UnavailableJudge implements JudgeClientInterface
{
    public function __construct(private string $reason)
    {
    }

    public function runMany(string $sourceCode, int $languageId, array $stdins, array $limits): array
    {
        throw new JudgeUnavailableException($this->reason);
    }
}