<?php

declare(strict_types=1);

namespace CodeLingo\Middleware;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\Request;

/**
 * CSRF protection (together with the SameSite=Lax cookie).
 * Every state-changing request must be JSON and carry X-Requested-With.
 * A page on another website cannot send both without our permission.
 */
final class CsrfGuard
{
    public function handle(Request $request, array $args = []): void
    {
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $isJson = str_starts_with($request->contentType(), 'application/json');
        $hasHeader = $request->header('X-Requested-With') === 'XMLHttpRequest';

        if (!$isJson || !$hasHeader) {
            throw new ApiException('csrf_rejected', 'Request rejected.', 403);
        }
    }
}