<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\ProfileService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for managing the logged-in user's own profile. */
final class ProfileController
{
    public function update(Request $request, array $params = []): void
    {
        $user = (new ProfileService())->updateProfile((array) $request->user(), $request->body());
        Response::ok(['user' => $user]);
    }

    public function updatePassword(Request $request, array $params = []): void
    {
        $userId = (int) ($request->user()['id'] ?? 0);
        (new ProfileService())->changePassword($userId, $request->body());
        Response::ok(['updated' => true]);
    }

    public function delete(Request $request, array $params = []): void
    {
        (new ProfileService())->deleteAccount((array) $request->user(), $request->body());
        Response::ok(['deleted' => true]);
    }
}