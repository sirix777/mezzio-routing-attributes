<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Cache;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheStorage;

use function chmod;
use function dirname;
use function escapeshellarg;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function implode;
use function is_dir;
use function is_file;
use function is_link;
use function mkdir;
use function rmdir;
use function shell_exec;
use function str_repeat;
use function symlink;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;

final class RouteCacheStorageTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_dir($path)) {
                chmod($path, 0o775);
            }
        }

        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);

                continue;
            }

            if (is_dir($path)) {
                rmdir($path);
            }
        }
    }

    public function testSaveIgnoresMkdirFailure(): void
    {
        $baseFile      = $this->createPath('mkdir-parent-file');
        $this->paths[] = $baseFile;
        file_put_contents($baseFile, '');

        $cacheFile = $baseFile . '/routes.php';

        (new RouteCacheStorage())->save($cacheFile, '<?php return [];');

        self::assertFalse(is_file($cacheFile));
    }

    public function testSaveIgnoresWriteFailure(): void
    {
        if ('Windows' === PHP_OS_FAMILY) {
            self::markTestSkipped('Windows does not enforce POSIX directory mode bits.');
        }

        $directory     = $this->createPath('write-disabled-dir');
        $this->paths[] = $directory;
        mkdir($directory, 0o775, true);
        chmod($directory, 0o555);

        $cacheFile = $directory . '/routes.php';

        (new RouteCacheStorage())->save($cacheFile, '<?php return [];');

        self::assertFalse(is_file($cacheFile));
    }

    public function testSaveReplacesAnExistingArtifact(): void
    {
        $cacheFile     = $this->createPath('existing-artifact');
        $this->paths[] = $cacheFile;
        file_put_contents($cacheFile, 'old artifact');

        self::assertTrue((new RouteCacheStorage())->save($cacheFile, 'new artifact'));
        self::assertSame('new artifact', file_get_contents($cacheFile));
    }

    public function testSaveCleansTemporaryFileWhenRenameFails(): void
    {
        $directory     = $this->createPath('rename-failure');
        $this->paths[] = $directory;
        mkdir($directory, 0o775, true);
        $cacheFile = $directory . '/' . str_repeat('x', 8192);
        $logger    = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(self::once())
            ->method('error')
            ->with(
                'Unable to write compiled route cache artifact.',
                self::callback(static fn (array $context): bool => 'replace_artifact' === $context['operation'])
            )
        ;

        self::assertFalse((new RouteCacheStorage($logger))->save($cacheFile, '<?php return [];'));

        self::assertSame([], glob($directory . '/.routing-attributes-*') ?: []);
    }

    public function testSaveRejectsSymlinkTargetWithoutChangingItsDestination(): void
    {
        $destination   = $this->createPath('symlink-destination');
        $cacheFile     = $this->createPath('symlink-cache');
        $this->paths[] = $destination;
        $this->paths[] = $cacheFile;
        file_put_contents($destination, 'original artifact');
        symlink($destination, $cacheFile);

        self::assertFalse((new RouteCacheStorage())->save($cacheFile, '<?php return [];'));
        self::assertTrue(is_link($cacheFile));
        self::assertSame('original artifact', file_get_contents($destination));
    }

    public function testSaveLogsStructuredFailureForUnsafeTarget(): void
    {
        $cacheFile     = $this->createPath('unsafe-target-directory');
        $this->paths[] = $cacheFile;
        mkdir($cacheFile, 0o775, true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(self::once())
            ->method('error')
            ->with(
                'Unable to write compiled route cache artifact.',
                self::callback(static fn (array $context): bool => 'validate_target' === $context['operation']
                    && $cacheFile === $context['cache_file'])
            )
        ;

        self::assertFalse((new RouteCacheStorage($logger))->save($cacheFile, '<?php return [];'));
    }

    public function testLoggerFailureDoesNotInterruptBestEffortSave(): void
    {
        $baseFile      = $this->createPath('throwing-logger-parent-file');
        $this->paths[] = $baseFile;
        file_put_contents($baseFile, '');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->willThrowException(new RuntimeException('Logger failed.'));

        self::assertFalse((new RouteCacheStorage($logger))->save($baseFile . '/routes.php', '<?php return [];'));
    }

    public function testSavedArtifactIsVisibleWithoutOpcacheTimestampValidation(): void
    {
        $cacheFile = sys_get_temp_dir() . '/routing-attributes-opcache-' . uniqid('', true) . '.php';
        $script    = sys_get_temp_dir() . '/routing-attributes-opcache-script-' . uniqid('', true) . '.php';
        file_put_contents($script, '<?php
            require ' . var_export(self::autoloadFile(), true) . ';
            $file = ' . var_export($cacheFile, true) . ';
            file_put_contents($file, "<?php return \'old\';");
            include $file;
            (new ' . RouteCacheStorage::class . '())->save($file, "<?php return \'new\';");
            echo include $file;
        ');

        try {
            $output = shell_exec(implode(' ', [
                escapeshellarg(PHP_BINARY),
                '-d opcache.enable_cli=1',
                '-d opcache.validate_timestamps=0',
                '-d opcache.file_update_protection=0',
                escapeshellarg($script),
            ]));

            self::assertSame('new', $output);
        } finally {
            unlink($script);
            if (is_file($cacheFile)) {
                unlink($cacheFile);
            }
        }
    }

    public function testRestrictedOpcacheApiDoesNotFailSaveUnderThrowingErrorHandler(): void
    {
        $cacheFile = sys_get_temp_dir() . '/routing-attributes-opcache-restricted-' . uniqid('', true) . '.php';
        $script    = sys_get_temp_dir() . '/routing-attributes-opcache-restricted-script-' . uniqid('', true) . '.php';
        file_put_contents($script, '<?php
            require ' . var_export(self::autoloadFile(), true) . ';
            set_error_handler(static function (int $severity, string $message): never {
                throw new ErrorException($message, 0, $severity);
            });
            var_export((new ' . RouteCacheStorage::class . '())->save(' . var_export($cacheFile, true) . ', "<?php return [];"));
        ');

        try {
            $output = shell_exec(implode(' ', [
                escapeshellarg(PHP_BINARY),
                '-d opcache.enable_cli=1',
                '-d opcache.restrict_api=/nonexistent',
                escapeshellarg($script),
                '2>&1',
            ]));

            self::assertSame('true', $output);
        } finally {
            unlink($script);
            if (is_file($cacheFile)) {
                unlink($cacheFile);
            }
        }
    }

    private function createPath(string $prefix): string
    {
        return sys_get_temp_dir() . '/mezzio-routing-attributes-' . $prefix . '-' . uniqid('', true);
    }

    /**
     * The loaded Composer autoloader: the lowest-dependency CI job installs it outside the repository.
     */
    private static function autoloadFile(): string
    {
        return dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php';
    }
}
