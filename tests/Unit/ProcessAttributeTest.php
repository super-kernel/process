<?php

declare(strict_types=1);

namespace SuperKernel\Process\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionException;
use SuperKernel\Annotator\Cache\AnnotationCache;
use SuperKernel\Annotator\Cache\AnnotationPublisher;
use SuperKernel\Annotator\Exception\AnnotationCacheException;
use SuperKernel\Annotator\Model\AttributeMetadata;
use SuperKernel\Annotator\Model\PackageAnnotations;
use SuperKernel\Contract\PackageManagerInterface;
use SuperKernel\Contract\PackageMetadataInterface;
use SuperKernel\Contract\VendorDirInterface;
use SuperKernel\Process\Attribute\Process;
use SuperKernel\Process\Contract\ProcessInterface;
use SuperKernel\Process\Provider\ProcessManagerProvider;
use SuperKernel\Process\Tests\Fixture\ConfiguredProcess;
use Throwable;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function rmdir;
use function str_ends_with;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

final class ProcessAttributeTest extends TestCase
{
    /** @throws ReflectionException When an expected public parameter or property cannot be reflected */
    public function testNullableOverridePreservesParameterNamesOrderAndBooleanTaskContract(): void
    {
        $reflection = new ReflectionClass(Process::class);
        $parameters = $reflection->getConstructor()->getParameters();
        self::assertSame('name', $parameters[0]->getName());
        self::assertSame('workerNum', $parameters[1]->getName());
        self::assertSame('enableCoroutine', $parameters[2]->getName());
        self::assertSame('?bool', (string) $parameters[2]->getType());
        self::assertNull($parameters[2]->getDefaultValue());
        $property = $reflection->getProperty('enableCoroutine');
        self::assertTrue($property->isPublic());
        self::assertTrue($property->isReadOnly());
        self::assertTrue($property->isPromoted());
        self::assertSame('?bool', (string) $property->getType());
        self::assertFalse($property->hasDefaultValue());
        self::assertNull(new Process()->enableCoroutine);
        self::assertNull(new Process(enableCoroutine: null)->enableCoroutine);
        self::assertTrue(new Process('named', 2, true)->enableCoroutine);
        self::assertFalse(new Process(name: 'named', workerNum: 2, enableCoroutine: false)->enableCoroutine);
        self::assertSame('bool', (string) new ReflectionClass(ProcessInterface::class)
            ->getProperty('enableCoroutine')->getType());
    }

    /** @throws Throwable When cache restoration, publication or registration fails */
    public function testSchemaThreeRequiresRebuildingAndCurrentSnapshotsPreserveExplicitFalse(): void
    {
        // Generated from ConfiguredProcess's omitted argument at commit 23323b1 using the actual scanner.
        $contents = file_get_contents(__DIR__ . '/../Fixture/legacy-process-annotations.ser');
        self::assertNotFalse($contents);
        $package = $this->createStub(PackageMetadataInterface::class);
        $package->method('version')->willReturn(null);
        $package->method('name')->willReturn('acme/process');
        $package->method('reference')->willReturn('before-null-coroutine');
        $packages = $this->createStub(PackageManagerInterface::class);
        $packages->method('all')->willReturn([
            $package,
        ]);
        $directory = tempnam(sys_get_temp_dir(), 'sk-process-cache-');
        unlink($directory);
        mkdir($directory);
        $vendor = $this->createStub(VendorDirInterface::class);
        $vendor->method('__toString')->willReturn($directory);
        $publisher = new AnnotationPublisher($vendor);
        $cache = new AnnotationCache($vendor);
        try {
            // Publish a current build, then put the legacy record in place of the package's published record, so
            // that the index stays the one the publisher wrote and only the record is from the old schema.
            $publisher->publish($packages, [
                new PackageAnnotations('acme/process', 'before-null-coroutine', [], [], []),
            ]);
            $records = [];
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            ) as $entry) {
                if (str_ends_with($entry->getPathname(), '/acme/process.ser')) {
                    $records[] = $entry->getPathname();
                }
            }
            self::assertCount(1, $records);
            file_put_contents($records[0], $contents);
            $task = new ConfiguredProcess($directory . '/executed', true);
            $container = $this->createMock(ContainerInterface::class);
            $container->expects(self::exactly(2))->method('get')->with(ConfiguredProcess::class)->willReturn($task);

            // The legacy record stores the former workNums property, so it fails to decode before its schema 3 is
            // even checked; either way the cache is rejected until skernel build rebuilds it.
            try {
                $cache->read($packages);
                self::fail('Schema 3 cannot establish whether any classes were skipped.');
            } catch (AnnotationCacheException $exception) {
                self::assertSame(
                    'The annotation cache for package acme/process cannot be decoded.',
                    $exception->getMessage(),
                );
            }

            // Current-schema snapshots still retain explicit false; only rebuilding omitted arguments yields null.
            $publisher->publish($packages, [
                new PackageAnnotations('acme/process', 'before-null-coroutine', [
                    ConfiguredProcess::class => [
                        new AttributeMetadata(new Process(enableCoroutine: false)),
                    ],
                ], [], []),
            ]);
            $restored = $cache->read($packages);
            $old = $restored->getClassesWithAttribute(Process::class)[ConfiguredProcess::class][0]->attribute();
            self::assertFalse($old->enableCoroutine);
            $oldEntry = new ProcessManagerProvider()($restored, $container)->get(ConfiguredProcess::class);
            self::assertFalse($oldEntry->enableCoroutine);
            self::assertNotSame($task, $oldEntry);
            self::assertTrue($task->enableCoroutine);

            $declared = new ReflectionClass(ConfiguredProcess::class)->getAttributes(Process::class)[0];
            $publisher->publish($packages, [
                new PackageAnnotations('acme/process', 'before-null-coroutine', [
                    ConfiguredProcess::class => [
                        new AttributeMetadata($declared->newInstance()),
                    ],
                ], [], []),
            ]);
            $rebuilt = $cache->read($packages);
            $fresh = $rebuilt->getClassesWithAttribute(Process::class)[ConfiguredProcess::class][0]->attribute();
            self::assertNull($fresh->enableCoroutine);
            $newEntry = new ProcessManagerProvider()($rebuilt, $container)->get(ConfiguredProcess::class);
            self::assertSame($task, $newEntry);
            self::assertTrue($newEntry->enableCoroutine);
            self::assertFileDoesNotExist($directory . '/executed');
        } finally {
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            ) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($directory);
        }
    }
}
