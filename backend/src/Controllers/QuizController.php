<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\QuizService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for quizzes. The routes have the "auth" middleware. */
final class QuizController
{
    public function show(Request $request, array $params = []): void
    {
        Response::ok((new QuizService())->getQuiz((int) $params['id'], $this->userId($request)));
    }

    public function check(Request $request, array $params = []): void
    {
        Response::ok((new QuizService())->checkAnswer((int) $params['id'], $this->userId($request), $request->body()));
    }

    public function submit(Request $request, array $params = []): void
    {
        Response::ok((new QuizService())->submit((int) $params['id'], $this->userId($request), $request->body()));
    }

    private function userId(Request $request): int
    {
        return (int) ($request->user()['id'] ?? 0);
    }
}