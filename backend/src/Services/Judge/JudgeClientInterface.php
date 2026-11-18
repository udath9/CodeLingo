<?php

declare(strict_types=1);

namespace CodeLingo\Services\Judge;

/** Anything that can run learner code safely. Today that is Judge0; Piston could be swapped in. */
interface JudgeClientInterface
{
    /**
     * Runs one program once for every stdin in $stdins and returns one result per stdin, in the same order.
     * Each result has: status_id (Judge0 status), stdout, stderr, compile_output, message, time_ms, memory_kb.
     *
     * @param list<string>        $stdins
     * @param array<string,mixed> $limits cpu_time_limit (seconds), wall_time_limit (seconds), memory_limit (KB)
     * @return list<array<string,mixed>>
     *
     * @throws JudgeUnavailableException when the code checker cannot be used (never the learner's fault)
     */
    public function runMany(string $sourceCode, int $languageId, array $stdins, array $limits): array;
}