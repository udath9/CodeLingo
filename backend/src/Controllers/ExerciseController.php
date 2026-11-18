<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\ExerciseService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for coding exercises. The routes have the "auth" middleware. */
final class ExerciseController
{
    public function show(Request $request, array $params = []): void
    {
        Response::ok((new ExerciseService())->show((int) $params['id'], $this->userId($request)));
    }

    public function run(Request $request, array $params = []): void
    {
        Response::ok((new ExerciseService())->run((int) $params['id'], $this->userId($request), $request->body()));
    }

    public function submit(Request $request, array $params = []): void
    {
        Response::ok((new ExerciseService())->submit((int) $params['id'], $this->userId($request), $request->body()));
    }

    public function attempt(Request $request, array $params = []): void
    {
        Response::ok((new ExerciseService())->attempt((int) $params['id'], $this->userId($request)));
    }

    private function userId(Request $request): int
    {
        return (int) ($request->user()['id'] ?? 0);
    }
}