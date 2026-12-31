<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\ComposerCommitService;
use CodeLingo\Services\ComposerVerificationService;
use CodeLingo\Services\InstructorComposerService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for AI Curriculum Composer sessions. Routes use ['auth', 'role:instructor,admin']. */
final class InstructorComposerController
{
    public function listSessions(Request $request, array $params = []): void
    {
        Response::ok((new InstructorComposerService())->listSessions((array) $request->user()));
    }

    public function createSession(Request $request, array $params = []): void
    {
        $result = (new InstructorComposerService())->createSession((array) $request->user(), $request->body());
        Response::ok($result, 201);
    }

    public function showSession(Request $request, array $params = []): void
    {
        Response::ok((new InstructorComposerService())->getSession((int) $params['id'], (array) $request->user()));
    }

    public function deleteSession(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new InstructorComposerService())->deleteSession($id, (array) $request->user());
        Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function sendMessage(Request $request, array $params = []): void
    {
        $result = (new InstructorComposerService())->sendMessage((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }

    public function verify(Request $request, array $params = []): void
    {
        $result = (new ComposerVerificationService())->verifySession((int) $params['id'], (array) $request->user());
        Response::ok($result);
    }

    public function commit(Request $request, array $params = []): void
    {
        $result = (new ComposerCommitService())->commitSession((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }
}