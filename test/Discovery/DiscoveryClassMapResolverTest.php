<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Discovery;

use Closure;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\Discovery\DiscoveryClassMapResolver;
use Sirix\Mezzio\Routing\Attributes\Discovery\DiscoveryFileInventory;
use Sirix\Mezzio\Routing\Attributes\Discovery\PhpClassNameParser;
use Sirix\Mezzio\Routing\Attributes\Discovery\Psr4ClassNameResolver;
use Sirix\Mezzio\Routing\Attributes\Discovery\RoutableClassFilter;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\NotMiddleware;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PingHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PingRequestHandler;

use function basename;
use function chdir;
use function copy;
use function getcwd;
use function glob;
use function is_dir;
use function is_file;
use function mkdir;
use function preg_match;
use function rmdir;
use function spl_autoload_register;
use function spl_autoload_unregister;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class DiscoveryClassMapResolverTest extends TestCase
{
    private const string NS = 'SirixTest\Mezzio\Routing\Attributes\Discovery\Fixture\Psr4Modules';

    private Closure $autoloader;

    /** @var non-empty-string */
    private string $tempDir;

    protected function setUp(): void
    {
        // The fixture classes live in src/ directories, so they need a Composer-style autoloader.
        $this->autoloader = static function(string $class): void {
            $prefix = self::NS . '\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file     = preg_match('#^(Mod[AB])/(.+)$#', $relative, $m) ? __DIR__ . '/Fixture/Psr4Modules/' . $m[1] . '/src/' . $m[2] . '.php' : __DIR__ . '/Fixture/Psr4Modules/' . $relative . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        };
        spl_autoload_register($this->autoloader);

        $this->tempDir = sys_get_temp_dir() . '/mezzio-routing-attributes-discovery-' . uniqid('', true);
        mkdir($this->tempDir, 0o775, true);

        $fixtures = [
            __DIR__ . '/../Extractor/Fixture/PingHandler.php',
            __DIR__ . '/../Extractor/Fixture/PingRequestHandler.php',
            __DIR__ . '/../Extractor/Fixture/NotMiddleware.php',
        ];

        foreach ($fixtures as $fixture) {
            copy($fixture, $this->tempDir . '/' . basename($fixture));
        }
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->autoloader);

        $files = glob($this->tempDir . '/*');
        if (false !== $files) {
            foreach ($files as $file) {
                unlink($file);
            }
        }

        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }

    public function testDiscoversOnlyRoutableClasses(): void
    {
        $classes = $this->createResolver()->resolve();

        self::assertContains(PingHandler::class, $classes);
        self::assertContains(PingRequestHandler::class, $classes);
        self::assertNotContains(NotMiddleware::class, $classes);
    }

    public function testResolvesWithPsr4Strategy(): void
    {
        $result = $this->createResolver('psr4', [
            'SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\\' => $this->tempDir,
        ])->resolve();

        self::assertContains(PingHandler::class, $result);
        self::assertContains(PingRequestHandler::class, $result);
        self::assertNotContains(NotMiddleware::class, $result);
    }

    public function testPsr4MappingsUseComposerOrientation(): void
    {
        $fixture = __DIR__ . '/Fixture/Psr4Modules';
        $mapping = [
            self::NS . '\ModA\\' => $fixture . '/ModA/src/',
            self::NS . '\ModB'   => $fixture . '/ModB/src',
        ];

        $psr4 = $this->createResolver('psr4', $mapping, [$fixture])->resolve();

        self::assertSame($this->createResolver('token', [], [$fixture])->resolve(), $psr4);
        self::assertContains(self::NS . '\ModA\Sub\ASubHandler', $psr4);
        self::assertContains(self::NS . '\ModB\BHandler', $psr4);
    }

    public function testPsr4WithRelativePaths(): void
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        chdir(__DIR__ . '/Fixture');

        try {
            $psr4 = $this->createResolver('psr4', [
                self::NS . '\ModA\\' => 'Psr4Modules/ModA/src/',
                self::NS . '\ModB'   => 'Psr4Modules/ModB/src',
            ], ['Psr4Modules'])->resolve();
            $token = $this->createResolver('token', [], ['Psr4Modules'])->resolve();
        } finally {
            chdir($cwd);
        }

        self::assertSame($token, $psr4);
        self::assertContains(self::NS . '\ModB\BHandler', $psr4);
    }

    public function testPsr4SkipsUncoveredFiles(): void
    {
        $fixture = __DIR__ . '/Fixture/Psr4Modules';

        $psr4 = $this->createResolver('psr4', [
            self::NS . '\ModA' => $fixture . '/ModA/src',
        ], [$fixture])->resolve();

        self::assertNotContains(self::NS . '\ModB\BHandler', $psr4);
        self::assertContains(self::NS . '\ModA\AHandler', $psr4);
    }

    public function testPsr4DoesNotIncludeNonClassFiles(): void
    {
        // ModB/src/bootstrap.php maps to a valid class name but declares no class and throws when included.
        $fixture = __DIR__ . '/Fixture/Psr4Modules';

        $psr4 = $this->createResolver('psr4', [
            self::NS . '\ModB' => $fixture . '/ModB/src',
        ], [$fixture . '/ModB/src'])->resolve();

        self::assertSame([self::NS . '\ModB\BHandler'], $psr4);
    }

    /**
     * @param 'psr4'|'token'                            $strategy
     * @param array<non-empty-string, non-empty-string> $psr4Mappings
     * @param null|list<non-empty-string>               $paths
     */
    private function createResolver(string $strategy = 'token', array $psr4Mappings = [], ?array $paths = null): DiscoveryClassMapResolver
    {
        $paths ??= [$this->tempDir];

        return new DiscoveryClassMapResolver(
            $strategy,
            new DiscoveryFileInventory($paths),
            new PhpClassNameParser(),
            new Psr4ClassNameResolver($psr4Mappings),
            new RoutableClassFilter()
        );
    }
}
