<?php

declare(strict_types=1);

namespace CodeLingo\Controllers;

use CodeLingo\Services\InstructorQuizService;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;

/** Thin controller for instructor quiz and question CRUD. Routes use ['auth', 'role:instructor,admin']. */
final class InstructorQuizController
{
    public function showByLesson(Request $request, array $params = []): void
    {
        Response::ok((new InstructorQuizService())->getLessonQuiz((int) $params['id'], (array) $request->user()));
    }

    public function createQuiz(Request $request, array $params = []): void
    {
        $quiz = (new InstructorQuizService())->createQuiz((array) $request->user(), $request->body());
        Response::ok(['quiz' => $quiz], 201);
    }

    public function updateQuiz(Request $request, array $params = []): void
    {
        $quiz = (new InstructorQuizService())->updateQuiz((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok(['quiz' => $quiz]);
    }

    public function deleteQuiz(Request $request, array $params = []): void
    {
        $id = (int) $params['id'];
        (new InstructorQuizService())->deleteQuiz($id, (array) $request->user());
        Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function createQuestion(Request $request, array $params = []): void
    {
        $result = (new InstructorQuizService())->createQuestion((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result, 201);
    }

    public function updateQuestion(Request $request, array $params = []): void
    {
        $result = (new InstructorQuizService())->updateQuestion((int) $params['id'], (array) $request->user(), $request->body());
        Response::ok($result);
    }

    public function deleteQuestion(Request $request, array $params = []): void
    {
        $result = (new InstructorQuizService())->deleteQuestion((int) $params['id'], (array) $request->user());
        Response::ok($result);
    }
}