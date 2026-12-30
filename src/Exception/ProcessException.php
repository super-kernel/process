<?php

declare(strict_types=1);

namespace SuperKernel\Process\Exception;

use RuntimeException;

/**
 * Reports a failed start, run, or shutdown of the process pool.
 */
final class ProcessException extends RuntimeException implements ProcessExceptionInterface
{
}
