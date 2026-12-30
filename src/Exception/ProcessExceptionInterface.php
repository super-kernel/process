<?php

declare(strict_types=1);

namespace SuperKernel\Process\Exception;

use Throwable;

/**
 * Marks failures owned by the Process component, so that callers can catch every one of them.
 */
interface ProcessExceptionInterface extends Throwable
{
}
