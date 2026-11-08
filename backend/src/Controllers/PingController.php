<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** TEMPORARY: proves the role middleware works. Remove when real admin and instructor endpoints exist. */
final class PingController
{
    public function admin(Request $request, array $params = []): void
    {
        Response::ok(['area' => 'admin', 'role' => $request->user()['role'] ?? null]);
    }

    public function instructor(Request $request, array $params = []): void
    {
        Response::ok(['area' => 'instructor', 'role' => $request->user()['role'] ?? null]);
    }
}