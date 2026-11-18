<?php

declare(strict_types=1);

namespace CodeLingo\Services\Judge;

use CodeLingo\Support\Config;

/** Picks the code checker from backend/.env. */
final class JudgeFactory
{
    public static function make(): JudgeClientInterface
    {
        $url = trim((string) Config::get('JUDGE0_URL', ''));

        if ($url === '') {
            return new UnavailableJudge('JUDGE0_URL is not set in backend/.env');
        }

        return new Judge0Client($url, (string) Config::get('JUDGE0_TOKEN', ''));
    }
}