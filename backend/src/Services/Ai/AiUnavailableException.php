<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use RuntimeException;

/** The AI service is busy, down, misconfigured or refused the request. Grading never depends on it. */
final class AiUnavailableException extends RuntimeException
{
}