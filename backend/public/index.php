<?php

declare(strict_types=1);

use CodeLingo\Middleware\AuthMiddleware;
use CodeLingo\Middleware\CsrfGuard;
use CodeLingo\Middleware\RoleMiddleware;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\Request;
use CodeLingo\Support\Response;
use FastRoute\Dispatcher;

require __DIR__ . '/../vendor/autoload.php';

// Never print PHP errors to the browser (they can leak paths and secrets). Log them instead.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Work in UTC. Each learner's own timezone is applied later (streaks, leaderboard).
date_default_timezone_set('UTC');

// Last-resort handler. ApiException = an expected error with its own status code;
// anything else is a bug, so we log it and send a generic 500.
set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof ApiException) {
        Response::error($e->errorCode, $e->getMessage(), $e->status, $e->fields);
    }

    error_log('Unhandled exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    Response::error('server_error', 'Something went wrong on our side.', 500);
});

Config::load(dirname(__DIR__));

$dispatcher = FastRoute\simpleDispatcher(require __DIR__ . '/../config/routes.php');

// Work out the request path and strip the /api prefix.
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = rawurldecode(is_string($path) ? $path : '/');

if ($path !== '/api' && !str_starts_with($path, '/api/')) {
    Response::error('not_found', 'Not found.', 404);
}
$path = substr($path, 4) ?: '/';

$request = new Request($method, $path);

// CSRF protection for every state-changing request.
(new CsrfGuard())->handle($request);

// Find the matching route, run its middleware, then its controller.
$result = $dispatcher->dispatch($method, $path);

if ($result[0] === Dispatcher::FOUND) {
    $handler = $result[1];
    [$class, $action] = $handler;
    $middleware = $handler[2] ?? [];

    $registry = [
        'auth' => AuthMiddleware::class,
        'role' => RoleMiddleware::class,
    ];

    foreach ($middleware as $spec) {
        // "role:admin,instructor" -> name "role", args ["admin", "instructor"]
        [$name, $argString] = array_pad(explode(':', $spec, 2), 2, '');
        $args = $argString === '' ? [] : explode(',', $argString);
        (new $registry[$name]())->handle($request, $args);
    }

    (new $class())->$action($request, $result[2]);
} elseif ($result[0] === Dispatcher::METHOD_NOT_ALLOWED) {
    header('Allow: ' . implode(', ', $result[1]));
    Response::error('method_not_allowed', 'Method not allowed.', 405);
} else {
    Response::error('not_found', 'Endpoint not found.', 404);
}