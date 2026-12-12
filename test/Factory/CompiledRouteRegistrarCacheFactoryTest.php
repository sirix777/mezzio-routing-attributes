<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Factory;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sirix\Mezzio\Routing\Attributes\Cache\NullRouteRegistrarCache;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheGenerator;
use Sirix\Mezzio\Routing\Attributes\CompiledRouteRegistrarCache;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\Factory\CompiledRouteRegistrarCacheFactory;
use Sirix\Mezzio\Routing\Attributes\MiddlewarePipelineFactory;
use Sirix\Mezzio\Routing\Attributes\ServiceMiddlewareResolver;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\InMemoryContainer;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\LoggerResolutionSpyContainer;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\RecordingRouteCollector;

use function file_put_contents;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use function var_export;

final class CompiledRouteRegistrarCacheFactoryTest extends TestCase
{
    public function testCreateFromCacheFileReturnsNullCacheWhenDisabled(): void
    {
        $cache = (new CompiledRouteRegistrarCacheFactory())->createFromCacheFile(null);

        self::assertInstanceOf(NullRouteRegistrarCache::class, $cache);
    }

    public function testCreateFromCacheFileReturnsCompiledCacheWhenFileIsConfigured(): void
    {
        $cache = (new CompiledRouteRegistrarCacheFactory())->createFromCacheFile('data/cache/routes.php');

        self::assertInstanceOf(CompiledRouteRegistrarCache::class, $cache);
    }

    public function testInvokeReadsEnabledCacheConfig(): void
    {
        $container = new InMemoryContainer([
            'config' => [
                'routing_attributes' => [
                    'cache' => [
                        'enabled' => true,
                        'file'    => 'data/cache/routes.php',
                    ],
                ],
            ],
        ]);

        $cache = (new CompiledRouteRegistrarCacheFactory())($container);

        self::assertInstanceOf(CompiledRouteRegistrarCache::class, $cache);
    }

    public function testInvokeUsesNullCacheWhenCacheConfigIsAbsent(): void
    {
        $container = new InMemoryContainer([
            'config' => [],
        ]);

        $cache = (new CompiledRouteRegistrarCacheFactory())($container);

        self::assertInstanceOf(NullRouteRegistrarCache::class, $cache);
    }

    public function testInvokeUsesNullCacheWhenCacheIsDisabledWithNonNullCacheFile(): void
    {
        $config = new RoutingAttributesConfig(
            classes: [],
            duplicateStrategy: 'ignore',
            handlersMode: 'callable',
            overrideMezzioRoutesListCommand: false,
            classicRoutesMiddlewareDisplay: 'resolved',
            cacheEnabled: false,
            cacheFile: 'data/cache/routes.php',
            cacheRelease: null,
            discoveryEnabled: false,
            discoveryPaths: [],
            discoveryStrategy: 'token',
            discoveryPsr4Mappings: [],
            discoveryPsr4FallbackToToken: true,
        );
        $container = new LoggerResolutionSpyContainer([
            RoutingAttributesConfig::class => $config,
        ]);

        $cache = (new CompiledRouteRegistrarCacheFactory())($container);

        self::assertInstanceOf(NullRouteRegistrarCache::class, $cache);
        self::assertContains('get:' . RoutingAttributesConfig::class, $container->resolutions);

        foreach ($container->resolutions as $resolution) {
            self::assertStringNotContainsString('LoggerInterface', $resolution);
        }
    }

    public function testInvokeForwardsWriteFailureToOptionalContainerLogger(): void
    {
        $cacheFile = sys_get_temp_dir() . '/routing-attributes-cache-logger-' . uniqid('', true);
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
        $container = new InMemoryContainer([
            'config'                 => [
                'routing_attributes' => [
                    'cache' => [
                        'enabled' => true,
                        'file'    => $cacheFile,
                    ],
                ],
            ],
            LoggerInterface::class   => $logger,
        ]);

        try {
            $cache = (new CompiledRouteRegistrarCacheFactory())($container);

            self::assertFalse($cache->save([]));
        } finally {
            rmdir($cacheFile);
        }
    }

    public function testInvokeForwardsRegistrationFallbackToOptionalContainerLogger(): void
    {
        $cacheFile = sys_get_temp_dir() . '/routing-attributes-cache-fallback-' . uniqid('', true) . '.php';
        $config    = [
            'routing_attributes' => [
                'cache' => [
                    'enabled' => true,
                    'file'    => $cacheFile,
                ],
            ],
        ];
        file_put_contents($cacheFile, "<?php\n\nreturn [\n"
            . "    'format_version' => " . RouteCacheGenerator::FORMAT_VERSION . ",\n"
            . "    'config_fingerprint' => " . var_export(RoutingAttributesConfig::fromRootConfig($config)->cacheFingerprint(), true) . ",\n"
            . "    'register' => static function(\$collector, \$pipelineFactory): void { throw new \\RuntimeException('boom'); },\n"
            . "];\n");
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $container = new InMemoryContainer([
            'config'               => $config,
            LoggerInterface::class => $logger,
        ]);

        try {
            $cache = (new CompiledRouteRegistrarCacheFactory())($container);

            self::assertFalse($cache->registerRoutes(
                new RecordingRouteCollector(),
                new MiddlewarePipelineFactory(new InMemoryContainer([]), new ServiceMiddlewareResolver())
            ));
        } finally {
            unlink($cacheFile);
        }
    }
}
