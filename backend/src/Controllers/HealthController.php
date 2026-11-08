<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Support\Config;
use CodeLingo\Support\Database;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;
use Throwable;

/** Thin controller: GET /api/health tells us the API and database are alive. */
final class HealthController
{
    /** @param array<string,string> $params route placeholders (none here) */
    public function index(Request $request, array $params = []): void
    {
        $database = 'up';
        try {
            Database::connection()->query('SELECT 1');
        } catch (Throwable $e) {
            error_log('Health check: database down: ' . $e->getMessage());
            $database = 'down';
        }

        $data = [
            'status'   => 'up',
            'app'      => 'CodeLingo',
            'database' => $database,
            'time'     => gmdate('c'),
        ];

        // Extra details only outside production, so we don't leak server info.
        if (!Config::isProduction()) {
            $data['env'] = Config::get('APP_ENV');
            $data['php'] = PHP_VERSION;
        }

        Response::ok($data);
    }
}