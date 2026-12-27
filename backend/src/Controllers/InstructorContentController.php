<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\InstructorContentService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for instructor path and lesson management. Routes use ['auth', 'role:instructor,admin']. */
final class InstructorContentController
{
    public function overview(Request $request, array $params = []): void
    {
        Response::ok((new InstructorContentService())->overview((array) $request->user()));
    }

    public function listPaths(Request $request, array $params = []): void
    {
        Response::ok((new InstructorContentService())->listPaths((array) $request->user()));
    }

    public function createPath(Request $request, array $params = []): void
    {
        $path = (new InstructorContentService())->createPath((array) $request->user(), $request->body());
        Response::ok(['path' => $path], 201);
    }

    public function updatePath(Request $request, array $params = []): void
    {
        $path = (new InstructorContentService())->updatePath((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok(['path' => $path]);
    }

    public function deletePath(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new InstructorContentService())->deletePath($id, (array) $request->user());
        Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function listPathLessons(Request $request, array $params = []): void
    {
        Response::ok((new InstructorContentService())->listLessonsForPath((int) $params['id'], (array) $request->user()));
    }

    public function showLesson(Request $request, array $params = []): void
    {
        $lesson = (new InstructorContentService())->getLesson((int) $params['id'], (array) $request->user());
        Response::ok(['lesson' => $lesson]);
    }

    public function createLesson(Request $request, array $params = []): void
    {
        $lesson = (new InstructorContentService())->createLesson((array) $request->user(), $request->body());
        Response::ok(['lesson' => $lesson], 201);
    }

    public function updateLesson(Request $request, array $params = []): void
    {
        $lesson = (new InstructorContentService())->updateLesson((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok(['lesson' => $lesson]);
    }

    public function deleteLesson(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new InstructorContentService())->deleteLesson($id, (array) $request->user());
        Response::ok(['deleted' => true, 'id' => $id]);
    }
}