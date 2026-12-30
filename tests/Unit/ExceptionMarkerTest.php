<?php

declare(strict_types=1);

namespace SuperKernel\Process\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SuperKernel\Process\Exception\ProcessException;
use SuperKernel\Process\Exception\ProcessExceptionInterface;
use SuperKernel\Process\Exception\ProcessNotFoundException;

use function is_a;

final class ExceptionMarkerTest extends TestCase
{
    public function testEveryExceptionOfThePackageImplementsItsMarker(): void
    {
        self::assertTrue(is_a(ProcessException::class, ProcessExceptionInterface::class, true));
        self::assertTrue(is_a(ProcessNotFoundException::class, ProcessExceptionInterface::class, true));
    }
}
