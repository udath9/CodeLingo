<?php

declare(strict_types=1);

namespace CodeLingo\Middleware;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\Request;

/** Route middleware "role:admin,instructor": the user's role must be in the list. Run it after "auth". */
final class RoleMiddleware
{
    /** @param string[] $args the allowed roles */
    public function handle(Request $request, array $args = []): void
    {
        $user = $request->user();
        if ($user === null) {
            throw new ApiException('unauthenticated', 'Please log in.', 401);
        }

        if (!in_array($user['role'], $args, true)) {
            throw new ApiException('forbidden', 'You do not have permission to do that.', 403);
        }
    }
}