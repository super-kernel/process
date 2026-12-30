<?php

declare(strict_types=1);

namespace SuperKernel\Process\Exception;

use OutOfBoundsException;

/**
 * Reports a lookup of a process name that no registration holds.
 */
final class ProcessNotFoundException extends OutOfBoundsException implements ProcessExceptionInterface
{
}
