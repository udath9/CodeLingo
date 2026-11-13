<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\LearningService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for lessons. The routes have the "auth" middleware. */
final class LessonController
{
    public function show(Request $request, array $params = []): void
    {
        $userId = (int) ($request->user()['id'] ?? 0);

        Response::ok((new LearningService())->getLesson((int) $params['id'], $userId));
    }

    public function complete(Request $request, array $params = []): void
    {
        $userId = (int) ($request->user()['id'] ?? 0);

        Response::ok((new LearningService())->completeLesson((int) $params['id'], $userId));
    }
}