<?php

declare(strict_types=1);

namespace CodeLingo\Middleware;

use CodeLingo\Repositories\UserRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Request;
use CodeLingo\Support\Session;

/**
 * Route middleware "auth": the request must come from a logged-in, active user.
 * The user is re-read from the database every time, so suspending an account or
 * changing a role takes effect immediately.
 */
final class AuthMiddleware
{
    public function handle(Request $request, array $args = []): void
    {
        $userId = Session::userId();
        $user = $userId === null ? null : (new UserRepository())->findById($userId);

        if ($user === null) {
            if ($userId !== null) {
                Session::destroy(); // the account was deleted
            }
            throw new ApiException('unauthenticated', 'Please log in.', 401);
        }

        if ($user['status'] === 'suspended') {
            Session::destroy();
            throw new ApiException('account_suspended', 'This account has been suspended.', 403);
        }
        if ($user['status'] !== 'active') {
            Session::destroy();
            throw new ApiException('unauthenticated', 'Please log in.', 401);
        }

        $request->setUser($user);
    }
}