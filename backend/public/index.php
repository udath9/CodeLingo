<?php

declare(strict_types=1);

use CodeLingo\Support\Config;
use CodeLingo\Support\Response;
use FastRoute\Dispatcher;

require __DIR__ . '/../vendor/autoload.php';

// Never print PHP errors to the browser (they can leak paths and secrets). Log them instead.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Work in UTC. Each learner's own timezone is applied later (streaks, leaderboard).
date_default_timezone_set('UTC');

// Last-resort handler: any unexpected problem becomes a generic JSON 500.
set_exception_handler(static function (Throwable $e): void {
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

// Find the matching route and run its controller.
$result = $dispatcher->dispatch($method, $path);

if ($result[0] === Dispatcher::FOUND) {
    [$class, $action] = $result[1];
    (new $class())->$action($result[2]);
} elseif ($result[0] === Dispatcher::METHOD_NOT_ALLOWED) {
    header('Allow: ' . implode(', ', $result[1]));
    Response::error('method_not_allowed', 'Method not allowed.', 405);
} else {
    Response::error('not_found', 'Endpoint not found.', 404);
}