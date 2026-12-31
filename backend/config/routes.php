<?php

declare(strict_types=1);

use CodeLingo\Controllers\AdminController;
use CodeLingo\Controllers\AuthController;
use CodeLingo\Controllers\ExerciseController;
use CodeLingo\Controllers\HealthController;
use CodeLingo\Controllers\HintController;
use CodeLingo\Controllers\InstructorComposerController;
use CodeLingo\Controllers\InstructorContentController;
use CodeLingo\Controllers\InstructorExerciseController;
use CodeLingo\Controllers\InstructorQuizController;
use CodeLingo\Controllers\LessonController;
use CodeLingo\Controllers\PathController;
use CodeLingo\Controllers\ProfileController;
use CodeLingo\Controllers\ProgressController;
use CodeLingo\Controllers\QuizController;
use FastRoute\RouteCollector;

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

    // Profile (any logged-in user, own account only)
    $r->addRoute('PUT', '/profile', [ProfileController::class, 'update', ['auth']]);
    $r->addRoute('PUT', '/profile/password', [ProfileController::class, 'updatePassword', ['auth']]);
    $r->addRoute('DELETE', '/profile', [ProfileController::class, 'delete', ['auth']]);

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

    // Instructor content management (instructors and admins)
    $r->addRoute('GET', '/instructor/overview', [InstructorContentController::class, 'overview', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/instructor/paths', [InstructorContentController::class, 'listPaths', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/paths', [InstructorContentController::class, 'createPath', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/paths/{id:\d+}', [InstructorContentController::class, 'updatePath', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/paths/{id:\d+}', [InstructorContentController::class, 'deletePath', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/instructor/paths/{id:\d+}/lessons', [InstructorContentController::class, 'listPathLessons', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/instructor/lessons/{id:\d+}', [InstructorContentController::class, 'showLesson', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/lessons', [InstructorContentController::class, 'createLesson', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/lessons/{id:\d+}', [InstructorContentController::class, 'updateLesson', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/lessons/{id:\d+}', [InstructorContentController::class, 'deleteLesson', ['auth', 'role:instructor,admin']]);

    // Instructor quizzes & questions (instructors and admins)
    $r->addRoute('GET', '/instructor/lessons/{id:\d+}/quiz', [InstructorQuizController::class, 'showByLesson', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/quizzes', [InstructorQuizController::class, 'createQuiz', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/quizzes/{id:\d+}', [InstructorQuizController::class, 'updateQuiz', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/quizzes/{id:\d+}', [InstructorQuizController::class, 'deleteQuiz', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/quizzes/{id:\d+}/questions', [InstructorQuizController::class, 'createQuestion', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/questions/{id:\d+}', [InstructorQuizController::class, 'updateQuestion', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/questions/{id:\d+}', [InstructorQuizController::class, 'deleteQuestion', ['auth', 'role:instructor,admin']]);

    // Instructor coding exercises, test cases & AI tools (instructors and admins)
    $r->addRoute('GET', '/instructor/lessons/{id:\d+}/exercises', [InstructorExerciseController::class, 'listByLesson', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/instructor/exercises/{id:\d+}', [InstructorExerciseController::class, 'show', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises', [InstructorExerciseController::class, 'create', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/exercises/{id:\d+}', [InstructorExerciseController::class, 'update', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/exercises/{id:\d+}', [InstructorExerciseController::class, 'delete', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises/{id:\d+}/tests', [InstructorExerciseController::class, 'createTest', ['auth', 'role:instructor,admin']]);
    $r->addRoute('PUT', '/instructor/tests/{id:\d+}', [InstructorExerciseController::class, 'updateTest', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/tests/{id:\d+}', [InstructorExerciseController::class, 'deleteTest', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises/{id:\d+}/validate-reference', [InstructorExerciseController::class, 'validateReference', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises/{id:\d+}/publish', [InstructorExerciseController::class, 'publish', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises/{id:\d+}/unpublish', [InstructorExerciseController::class, 'unpublish', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/exercises/{id:\d+}/generate-tests', [InstructorExerciseController::class, 'generateTests', ['auth', 'role:instructor,admin']]);

    // Instructor AI Curriculum Composer (instructors and admins)
    $r->addRoute('GET', '/instructor/composer/sessions', [InstructorComposerController::class, 'listSessions', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/composer/sessions', [InstructorComposerController::class, 'createSession', ['auth', 'role:instructor,admin']]);
    $r->addRoute('GET', '/instructor/composer/sessions/{id:\d+}', [InstructorComposerController::class, 'showSession', ['auth', 'role:instructor,admin']]);
    $r->addRoute('DELETE', '/instructor/composer/sessions/{id:\d+}', [InstructorComposerController::class, 'deleteSession', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/composer/sessions/{id:\d+}/message', [InstructorComposerController::class, 'sendMessage', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/composer/sessions/{id:\d+}/verify', [InstructorComposerController::class, 'verify', ['auth', 'role:instructor,admin']]);
    $r->addRoute('POST', '/instructor/composer/sessions/{id:\d+}/commit', [InstructorComposerController::class, 'commit', ['auth', 'role:instructor,admin']]);

    // Admin (admins only)
    $r->addRoute('GET', '/admin/stats', [AdminController::class, 'stats', ['auth', 'role:admin']]);
    $r->addRoute('GET', '/admin/users', [AdminController::class, 'listUsers', ['auth', 'role:admin']]);
    $r->addRoute('PUT', '/admin/users/{id:\d+}', [AdminController::class, 'updateUser', ['auth', 'role:admin']]);
    $r->addRoute('DELETE', '/admin/users/{id:\d+}', [AdminController::class, 'deleteUser', ['auth', 'role:admin']]);
    $r->addRoute('GET', '/admin/achievements', [AdminController::class, 'listAchievements', ['auth', 'role:admin']]);
    $r->addRoute('POST', '/admin/achievements', [AdminController::class, 'createAchievement', ['auth', 'role:admin']]);
    $r->addRoute('PUT', '/admin/achievements/{id:\d+}', [AdminController::class, 'updateAchievement', ['auth', 'role:admin']]);
    $r->addRoute('DELETE', '/admin/achievements/{id:\d+}', [AdminController::class, 'deleteAchievement', ['auth', 'role:admin']]);
    $r->addRoute('GET', '/admin/instructor-history', [AdminController::class, 'instructorHistory', ['auth', 'role:admin']]);
};