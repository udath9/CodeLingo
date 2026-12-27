<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\AdminService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for admin endpoints. Every route uses ['auth', 'role:admin']. */
final class AdminController
{
    public function stats(Request $request, array $params = []): void
    {
        Response::ok((new AdminService())->getStats());
    }

    public function listUsers(Request $request, array $params = []): void
    {
        $search = is_string($_GET['search'] ?? null) ? $_GET['search'] : '';
        $role = is_string($_GET['role'] ?? null) ? $_GET['role'] : '';
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $page = is_numeric($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        $limit = is_numeric($_GET['limit'] ?? null) ? (int) $_GET['limit'] : 20;

        Response::ok((new AdminService())->listUsers($search, $role, $status, $page, $limit));
    }

    public function updateUser(Request $request, array $params = []): void
    {
        $adminId = (int) ($request->user()['id'] ?? 0);
        $user = (new AdminService())->updateUser((int) $params['id'], $adminId, $request->body());
        Response::ok(['user' => $user]);
    }

    public function deleteUser(Request $request, array $params = []): void
    {
        $adminId = (int) ($request->user()['id'] ?? 0);
        $targetId = (int) $params['id'];
        (new AdminService())->deleteUser($targetId, $adminId);
        Response::ok(['deleted' => true, 'id' => $targetId]);
    }

    public function listAchievements(Request $request, array $params = []): void
    {
        Response::ok((new AdminService())->listAchievements());
    }

    public function createAchievement(Request $request, array $params = []): void
    {
        $achievement = (new AdminService())->createAchievement($request->body());
        Response::ok(['achievement' => $achievement], 201);
    }

    public function updateAchievement(Request $request, array $params = []): void
    {
        $achievement = (new AdminService())->updateAchievement((int) $params['id'], $request->body());
        Response::ok(['achievement' => $achievement]);
    }

    public function deleteAchievement(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new AdminService())->deleteAchievement($id);
        Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function instructorHistory(Request $request, array $params = []): void
    {
        $search = is_string($_GET['search'] ?? null) ? $_GET['search'] : '';
        $entityType = is_string($_GET['entity_type'] ?? null) ? $_GET['entity_type'] : '';
        $action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
        $page = is_numeric($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        $limit = is_numeric($_GET['limit'] ?? null) ? (int) $_GET['limit'] : 20;

        Response::ok((new AdminService())->listInstructorHistory($search, $entityType, $action, $page, $limit));
    }
}