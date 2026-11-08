<?php

declare(strict_types=1);

namespace CodeLingo\Support;

use RuntimeException;

/**
 * Throw this anywhere to stop the request with a clean JSON error.
 * The front controller catches it and sends the { ok:false, error:{...} } envelope.
 */
final class ApiException extends RuntimeException
{
    /** @param array<string,string> $fields per-field messages (for 422 validation errors) */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $fields = []
    ) {
        parent::__construct($message);
    }
}