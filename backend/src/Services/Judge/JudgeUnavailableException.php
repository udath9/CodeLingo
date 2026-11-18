<?php

declare(strict_types=1);

namespace CodeLingo\Services\Judge;

use RuntimeException;

/** The code checker is down, misconfigured, or answered nonsense. */
final class JudgeUnavailableException extends RuntimeException
{
}