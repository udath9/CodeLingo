<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\ProgressService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for the dashboard data, badges and leaderboard. The routes have the "auth" middleware. */
final class ProgressController
{
    public function index(Request $request, array $params = []): void
    {
        Response::ok((new ProgressService())->dashboard($this->userId($request)));
    }

    public function achievements(Request $request, array $params = []): void
    {
        Response::ok((new ProgressService())->achievements($this->userId($request)));
    }

    public function leaderboard(Request $request, array $params = []): void
    {
        $user = $request->user() ?? [];

        Response::ok((new ProgressService())->leaderboard(
            (int) ($user['id'] ?? 0),
            (int) ($user['show_on_leaderboard'] ?? 1) === 1,
            $request->query('scope') ?? 'weekly'
        ));
    }

    private function userId(Request $request): int
    {
        return (int) ($request->user()['id'] ?? 0);
    }
}