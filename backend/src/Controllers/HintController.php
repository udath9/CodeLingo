<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\HintService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for AI hints. The routes have the "auth" middleware. */
final class HintController
{
    /** POST /attempts/{id}/hint with { "level": 1 | 2 | 3 } */
    public function create(Request $request, array $params = []): void
    {
        Response::ok((new HintService())->hint((int) $params['id'], $this->userId($request), $request->body()));
    }

    /** GET /exercises/{id}/hints */
    public function index(Request $request, array $params = []): void
    {
        Response::ok((new HintService())->listForExercise((int) $params['id'], $this->userId($request)));
    }

    private function userId(Request $request): int
    {
        return (int) ($request->user()['id'] ?? 0);
    }
}