<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Support\Config;
use CodeLingo\Support\Response;

/** Thin controller: GET /api/health tells us the API is alive. */
final class HealthController
{
    /** @param array<string,string> $params route placeholders (none here) */
    public function index(array $params = []): void
    {
        $data = [
            'status' => 'up',
            'app'    => 'CodeLingo',
            'time'   => gmdate('c'),
        ];

        // Extra details only outside production, so we don't leak server info.
        if (!Config::isProduction()) {
            $data['env'] = Config::get('APP_ENV');
            $data['php'] = PHP_VERSION;
        }

        Response::ok($data);
    }
}