<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\LearningService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for learning paths. The routes have the "auth" middleware. */
final class PathController
{
    public function index(Request $request, array $params = []): void
    {
        $userId = (int) ($request->user()['id'] ?? 0);

        Response::ok(['paths' => (new LearningService())->listPaths($userId)]);
    }

    public function show(Request $request, array $params = []): void
    {
        $userId = (int) ($request->user()['id'] ?? 0);

        Response::ok((new LearningService())->getPath((int) $params['id'], $userId));
    }
}