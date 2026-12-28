<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\InstructorAiTestService;
use CodeLingo\Services\InstructorExerciseService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for instructor coding exercise, test-case CRUD and AI test generation. */
final class InstructorExerciseController
{
    public function listByLesson(Request $request, array $params = []): void
    {
        Response::ok((new InstructorExerciseService())->listLessonExercises((int) $params['id'], (array) $request->user()));
    }

    public function show(Request $request, array $params = []): void
    {
        Response::ok((new InstructorExerciseService())->getExercise((int) $params['id'], (array) $request->user()));
    }

    public function create(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->createExercise((array) $request->user(), $request->body());
        Response::ok($result, 201);
    }

    public function update(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->updateExercise((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }

    public function delete(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new InstructorExerciseService())->deleteExercise($id, (array) $request->user());
        Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function createTest(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->createTest((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result, 201);
    }

    public function updateTest(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->updateTest((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }

    public function deleteTest(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->deleteTest((int) $params['id'], (array) $request->user());
        Response::ok($result);
    }

    public function validateReference(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->validateReference((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }

    public function publish(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->publishExercise((int) $params['id'], (array) $request->user());
        Response::ok($result);
    }

    public function unpublish(Request $request, array $params = []): void
    {
        $result = (new InstructorExerciseService())->unpublishExercise((int) $params['id'], (array) $request->user());
        Response::ok($result);
    }

    public function generateTests(Request $request, array $params = []): void
    {
        $result = (new InstructorAiTestService())->generateTests((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }
}