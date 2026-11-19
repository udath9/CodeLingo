<?php

declare(strict_types=1);

use CodeLingo\Controllers\AuthController;
use CodeLingo\Controllers\HealthController;
use CodeLingo\Controllers\LessonController;
use CodeLingo\Controllers\PathController;
use CodeLingo\Controllers\PingController;
use CodeLingo\Controllers\ProgressController;
use CodeLingo\Controllers\QuizController;
use FastRoute\RouteCollector;
use CodeLingo\Controllers\ExerciseController;
use CodeLingo\Controllers\HintController;

/**
 * All API routes. Paths are written WITHOUT the /api prefix.
 * A handler is [ControllerClass, 'method'] or [ControllerClass, 'method', ['middleware', ...]].
 * Middleware names: 'auth' (must be logged in) and 'role:admin,instructor' (role must match).
 */
return static function (RouteCollector $r): void {
    $r->addRoute('GET', '/health', [HealthController::class, 'index']);

    // Authentication
    $r->addRoute('POST', '/auth/register', [AuthController::class, 'register']);
    $r->addRoute('POST', '/auth/login', [AuthController::class, 'login']);
    $r->addRoute('POST', '/auth/logout', [AuthController::class, 'logout']);
    $r->addRoute('GET', '/auth/me', [AuthController::class, 'me', ['auth']]);

    // Learning (any logged-in user)
    $r->addRoute('GET', '/paths', [PathController::class, 'index', ['auth']]);
    $r->addRoute('GET', '/paths/{id:\d+}', [PathController::class, 'show', ['auth']]);
    $r->addRoute('GET', '/lessons/{id:\d+}', [LessonController::class, 'show', ['auth']]);
    $r->addRoute('POST', '/lessons/{id:\d+}/complete', [LessonController::class, 'complete', ['auth']]);

    // Quizzes
    $r->addRoute('GET', '/quizzes/{id:\d+}', [QuizController::class, 'show', ['auth']]);
    $r->addRoute('POST', '/quizzes/{id:\d+}/check', [QuizController::class, 'check', ['auth']]);
    $r->addRoute('POST', '/quizzes/{id:\d+}/submit', [QuizController::class, 'submit', ['auth']]);

    // Progress, badges and leaderboard
    $r->addRoute('GET', '/progress', [ProgressController::class, 'index', ['auth']]);
    $r->addRoute('GET', '/achievements', [ProgressController::class, 'achievements', ['auth']]);
    $r->addRoute('GET', '/leaderboard', [ProgressController::class, 'leaderboard', ['auth']]);
    
    // Coding exercises
    $r->addRoute('GET', '/exercises/{id:\d+}', [ExerciseController::class, 'show', ['auth']]);
    $r->addRoute('POST', '/exercises/{id:\d+}/run', [ExerciseController::class, 'run', ['auth']]);
    $r->addRoute('POST', '/exercises/{id:\d+}/submit', [ExerciseController::class, 'submit', ['auth']]);
    $r->addRoute('GET', '/attempts/{id:\d+}', [ExerciseController::class, 'attempt', ['auth']]);

    // AI hints
    $r->addRoute('POST', '/attempts/{id:\d+}/hint', [HintController::class, 'create', ['auth']]);
    $r->addRoute('GET', '/exercises/{id:\d+}/hints', [HintController::class, 'index', ['auth']]);

    // TEMPORARY: role checks (removed in Phase 7)
    $r->addRoute('GET', '/instructor/ping', [PingController::class, 'instructor', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/admin/ping', [PingController::class, 'admin', ['auth', 'role:admin']]);
};