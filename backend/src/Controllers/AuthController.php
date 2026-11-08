<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\AuthService;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller: pass the input to AuthService, return JSON. */
final class AuthController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function register(Request $request, array $params = []): void
    {
        $user = $this->auth->register($request->body(), $request->ip());
        Response::ok(['user' => $user], 201);
    }

    public function login(Request $request, array $params = []): void
    {
        $user = $this->auth->login($request->body(), $request->ip());
        Response::ok(['user' => $user]);
    }

    public function logout(Request $request, array $params = []): void
    {
        $this->auth->logout();
        Response::ok(null);
    }

    /** Route has the "auth" middleware, so the user is already loaded. */
    public function me(Request $request, array $params = []): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('unauthenticated', 'Please log in.', 401);
        }

        Response::ok(['user' => AuthService::publicUser($user)]);
    }
}