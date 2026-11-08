<?php

declare(strict_types=1);

use CodeLingo\Controllers\HealthController;
use FastRoute\RouteCollector;

/**
 * All API routes. Paths are written WITHOUT the /api prefix.
 * Each handler is [ControllerClass, 'method'].
 */
return static function (RouteCollector $r): void {
    $r->addRoute('GET', '/health', [HealthController::class, 'index']);
};