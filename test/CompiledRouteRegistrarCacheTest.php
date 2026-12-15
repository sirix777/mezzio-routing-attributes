<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use Mezzio\Router\Exception\DuplicateRouteException;
use Mezzio\Router\RouteCollectorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheGenerator;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheLoader;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheStorage;
use Sirix\Mezzio\Routing\Attributes\CompiledRouteRegistrarCache;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;
use Sirix\Mezzio\Routing\Attributes\MiddlewarePipelineFactory;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use Sirix\Mezzio\Routing\Attributes\RouteMiddlewareDisplay;
use Sirix\Mezzio\Routing\Attributes\RouteRegistrar;
use Sirix\Mezzio\Routing\Attributes\ServiceMiddlewareResolver;
use Sirix\Mezzio\Routing\Contracts\MiddlewareFactoryInterface;
use Sirix\Mezzio\Routing\Contracts\MiddlewareSpecification;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AggregatingModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\HandleModifierClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\SpecificationMiddlewareFactory;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\SpecificationModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\AttributeRouteExtractorBuilder;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\CacheDefaultWithSetState;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\InMemoryContainer;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\RecordingRouteCollector;
use stdClass;

use function array_unique;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function fopen;
use function in_array;
use function ini_get;
use function ini_set;
use function is_dir;
use function is_file;
use function mkdir;
use function rmdir;
use function sprintf;
use function substr_count;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class CompiledRouteRegistrarCacheTest extends TestCase
{
    /** @var list<string> */
    private array $cacheFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->cacheFiles as $cacheFile) {
            if (is_file($cacheFile)) {
                unlink($cacheFile);

                continue;
            }

            if (is_dir($cacheFile)) {
                rmdir($cacheFile);
            }
        }
    }

    public function testSaveAndRegisterRoutesRoundTrip(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $cache->save([
            new RouteDefinition('/compiled', ['GET'], 'handler.service', 'process', ['mw.service'], 'compiled.route'),
        ]);

        $collector = $this->registerRoutes($cache);

        self::assertSame(1, $collector->routeCalls);
        self::assertSame('/compiled', $collector->routes[0]->getPath());
        self::assertSame(['GET'], $collector->routes[0]->getAllowedMethods());
        self::assertSame('compiled.route', $collector->routes[0]->getName());
        self::assertStringContainsString('compiled.route', (string) file_get_contents($cacheFile));
    }

    public function testRegistrarFailureBeforeAnyRouteIsAMiss(): void
    {
        $cacheFile = $this->createCacheFilePath();
        $this->writeArtifact($cacheFile, "throw new \\RuntimeException('boom');");
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(
                self::isString(),
                self::callback(static fn (array $context): bool => $cacheFile === $context['cache_file']
                    && $context['exception'] instanceof RuntimeException
                    && 'boom' === $context['exception']->getMessage())
            )
        ;
        $collector = new RecordingRouteCollector();

        self::assertFalse($this->createCache($cacheFile, '', $logger)->registerRoutes($collector, $this->pipelineFactory()));
        self::assertSame([], $collector->getRoutes());
    }

    public function testSaveAfterRegistrarFailureReplacesRememberedArtifact(): void
    {
        $cacheFile = $this->createCacheFilePath();
        $this->writeArtifact($cacheFile, "throw new \\RuntimeException('boom');");
        $cache = $this->createCache($cacheFile);

        self::assertFalse($cache->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory()));
        self::assertTrue($cache->save([
            new RouteDefinition('/rebuilt', ['GET'], 'handler.service', 'process', [], 'rebuilt.route'),
        ]));

        self::assertSame('rebuilt.route', $this->registerRoutes($cache)->routes[0]->getName());
    }

    public function testLoggerFailureDoesNotPreventFallbackToExtraction(): void
    {
        $cacheFile = $this->createCacheFilePath();
        $this->writeArtifact($cacheFile, "throw new \\RuntimeException('boom');");
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->willThrowException(new RuntimeException('Logger failed.'));

        self::assertFalse($this->createCache($cacheFile, '', $logger)->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory()));
    }

    public function testRouterExceptionBeforeAnyRouteStillThrows(): void
    {
        $cacheFile = $this->createCacheFilePath();
        $this->writeArtifact($cacheFile, 'throw new \\' . DuplicateRouteException::class . "('duplicate');");
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to register compiled routes: duplicate');

        $this->createCache($cacheFile, '', $logger)->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory());
    }

    public function testRegistrarFailureAfterRegisteringRoutesThrows(): void
    {
        $cacheFile = $this->createCacheFilePath();
        $this->writeArtifact(
            $cacheFile,
            "\$collector->route('/partial', new \\" . TestMiddleware::class . "(), ['GET'], 'partial');\n"
            . "        throw new \\RuntimeException('boom');"
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to register compiled routes: boom');

        $this->createCache($cacheFile, '', $logger)->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory());
    }

    public function testRegisterRoutesReturnsFalseWhenCacheFileMissing(): void
    {
        $cache = $this->createCache($this->createCacheFilePath());

        self::assertFalse($cache->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory()));
    }

    public function testRegisterRoutesIgnoresMetaDifferences(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $writer             = $this->createCache($cacheFile);
        $reader             = $this->createCache($cacheFile);

        $writer->save([
            new RouteDefinition('/compiled', ['GET'], 'handler.service', 'process', [], 'compiled.route'),
        ]);

        self::assertSame(1, $this->registerRoutes($reader)->routeCalls);
    }

    public function testTreatsArtifactFromPreviousDeploymentReleaseAsCacheMiss(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $firstRelease       = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes' => ['App\Handler\RouteBearingClass'],
                'cache'   => [
                    'enabled' => true,
                    'file'    => $cacheFile,
                    'release' => 'first-release',
                ],
            ],
        ]);
        $secondRelease      = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes' => ['App\Handler\RouteBearingClass'],
                'cache'   => [
                    'enabled' => true,
                    'file'    => $cacheFile,
                    'release' => 'second-release',
                ],
            ],
        ]);
        $writer             = $this->createCache($cacheFile, $firstRelease->cacheFingerprint());
        $reader             = $this->createCache($cacheFile, $secondRelease->cacheFingerprint());

        self::assertTrue($writer->save([
            new RouteDefinition('/compiled', ['GET'], 'handler.service', 'process', [], 'compiled.route'),
        ]));

        self::assertFalse($reader->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory()));
    }

    public function testCompiledCacheUsesSharedNameNormalization(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $cache->save([
            new RouteDefinition('/compiled-blank-name', ['GET'], 'handler.service', 'process', [], '   '),
        ]);

        $collector = $this->registerRoutes($cache);

        self::assertNull($collector->lastName);
    }

    public function testCompiledCacheRegistersAllRoutes(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $cache->save([
            new RouteDefinition('/compiled/one', ['GET'], 'handler.service', 'process', ['mw.shared'], 'compiled.one'),
            new RouteDefinition('/compiled/two', ['GET'], 'handler.service', 'process', ['mw.shared'], 'compiled.two'),
        ]);

        self::assertSame(2, $this->registerRoutes($cache)->routeCalls);
    }

    public function testRegistersUsingCollectorAndPipelineFactory(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);
        self::assertTrue($cache->save([
            new RouteDefinition('/legacy', ['GET'], 'handler.service', 'process', [], 'legacy.route'),
        ]));

        $collector = new RecordingRouteCollector();

        self::assertTrue($cache->registerRoutes(
            $collector,
            $this->pipelineFactory()
        ));
        self::assertSame(1, $collector->routeCalls);
    }

    public function testRegisterRoutesWorksForLargeRouteSet(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $routes = [];
        for ($i = 1; $i <= 1200; ++$i) {
            $routes[] = new RouteDefinition(
                '/bulk/' . $i,
                ['GET'],
                'handler.service',
                'process',
                ['mw.shared'],
                'bulk.route.' . $i
            );
        }

        $cache->save($routes);

        $collector = $this->registerRoutes($cache);
        self::assertSame(1200, $collector->routeCalls);
        self::assertSame('/bulk/1', $collector->routes[0]->getPath());
        self::assertSame('/bulk/1200', $collector->routes[1199]->getPath());
        self::assertCount(1, array_unique($collector->middlewareIds));
        self::assertSinglePreparedRowsArtifact((string) file_get_contents($cacheFile));
    }

    public function testCompiledCacheUsesSinglePreparedRowsArtifact(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $routes = [];
        for ($i = 1; $i <= 17; ++$i) {
            $routes[] = new RouteDefinition('/prepared/' . $i, ['GET'], 'handler.service', 'process', ['mw.shared'], 'prepared.route.' . $i);
        }

        $cache->save($routes);

        $content = (string) file_get_contents($cacheFile);
        $this->assertSinglePreparedRowsArtifact($content);
        self::assertSame(1, substr_count($content, 'createUncachedFromSignature'));
        self::assertSame(1, substr_count($content, "'mw.shared -> handler.service::process'"));
        self::assertSame(17, $this->registerRoutes($cache)->routeCalls);
    }

    public function testSaveAndRegisterRoutesWithMiddlewareSpecificationRoundTrip(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);
        $createdMiddleware  = new class implements MiddlewareInterface {
            public int $processCalls = 0;

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                ++$this->processCalls;

                return $handler->handle($request);
            }
        };
        $factory            = new class($createdMiddleware) implements MiddlewareFactoryInterface {
            public int $createCalls = 0;

            public ?MiddlewareSpecification $receivedSpecification = null;

            public function __construct(private readonly MiddlewareInterface $middleware) {}

            public function create(ContainerInterface $container, MiddlewareSpecification $specification): MiddlewareInterface
            {
                ++$this->createCalls;
                $this->receivedSpecification = $specification;

                return $this->middleware;
            }
        };
        $specification      = new MiddlewareSpecification('middleware.spec', $factory::class, [
            'profile' => 'admin',
        ]);

        self::assertTrue($cache->save([
            new RouteDefinition('/compiled-spec', ['GET'], 'handler.service', 'process', [$specification], 'compiled.spec.route'),
        ]));

        $contents = (string) file_get_contents($cacheFile);
        self::assertStringContainsString(MiddlewareSpecification::class . '::__set_state', $contents);

        $collector = new RecordingRouteCollector();
        self::assertTrue($cache->registerRoutes($collector, $this->pipelineFactory([
            $factory::class => $factory,
        ])));
        $response = $this->createStub(ResponseInterface::class);
        $terminal = new readonly class($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        self::assertSame($response, $collector->routes[0]->getMiddleware()->process(
            $this->createStub(ServerRequestInterface::class),
            $terminal
        ));
        self::assertSame(1, $factory->createCalls);
        self::assertSame(1, $createdMiddleware->processCalls);
        self::assertNotSame($specification, $factory->receivedSpecification);
        self::assertInstanceOf(MiddlewareSpecification::class, $factory->receivedSpecification);
        self::assertSame($specification->service, $factory->receivedSpecification->service);
        self::assertSame($specification->factory, $factory->receivedSpecification->factory);
        self::assertSame($specification->arguments, $factory->receivedSpecification->arguments);
    }

    public function testDoesNotDeduplicateDelimitedSpecificationAndStringSignaturesInCache(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        self::assertTrue($cache->save([
            new RouteDefinition(
                '/compiled-spec-signature',
                ['GET'],
                'handler.service',
                'process',
                [new MiddlewareSpecification('profile', 'factory.id', [])],
                'compiled.spec.signature'
            ),
            new RouteDefinition(
                '/compiled-string-signature',
                ['GET'],
                'handler.service',
                'process',
                ['profile', 'factory.id', 'a:0:{}'],
                'compiled.string.signature'
            ),
        ]));

        self::assertSame(2, substr_count((string) file_get_contents($cacheFile), 'createUncachedFromSignature'));
        self::assertCount(2, array_unique($this->registerRoutes($cache)->middlewareIds));
    }

    public function testSpecificationModifierExtractsAndRegistersThroughColdAndWarmedCachePaths(): void
    {
        SpecificationMiddlewareFactory::$createCalls = 0;
        $routes                                      = AttributeRouteExtractorBuilder::create()->extract([SpecificationModifierHandler::class]);

        self::assertCount(1, $routes);
        self::assertInstanceOf(MiddlewareSpecification::class, $routes[0]->middlewareServices[0]);

        $coldCollector = new RecordingRouteCollector();
        (new RouteRegistrar())->register($coldCollector, $routes, $this->pipelineFactory([
            SpecificationModifierHandler::class   => $this->routeHandlerService(),
            SpecificationMiddlewareFactory::class => new SpecificationMiddlewareFactory(),
        ]));
        $this->processRouteMiddleware($coldCollector);

        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);
        self::assertTrue($cache->save($routes));
        $cachedCollector = new RecordingRouteCollector();
        self::assertTrue($cache->registerRoutes($cachedCollector, $this->pipelineFactory([
            SpecificationModifierHandler::class   => $this->routeHandlerService(),
            SpecificationMiddlewareFactory::class => new SpecificationMiddlewareFactory(),
        ])));
        $this->processRouteMiddleware($cachedCollector);

        self::assertSame(2, SpecificationMiddlewareFactory::$createCalls);
    }

    public function testClassRouteHandlerModifiersSurviveCompiledCache(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([HandleModifierClassRouteHandler::class]);

        $coldCollector = new RecordingRouteCollector();
        (new RouteRegistrar())->register($coldCollector, $routes, $this->pipelineFactory());
        $coldDisplay = $coldCollector->routes[0]->getOptions()[RouteMiddlewareDisplay::ROUTE_OPTION_MIDDLEWARE_DISPLAY] ?? null;
        self::assertIsString($coldDisplay);
        self::assertStringContainsString('handle.mw', $coldDisplay);

        $cacheFile = $this->createCacheFilePath();
        self::assertTrue($this->createCache($cacheFile)->save($routes));

        // A fresh cache instance never extracts, so a successful registration proves the artifact was read.
        $cachedCollector = $this->registerRoutes($this->createCache($cacheFile));

        self::assertSame(
            $coldDisplay,
            $cachedCollector->routes[0]->getOptions()[RouteMiddlewareDisplay::ROUTE_OPTION_MIDDLEWARE_DISPLAY] ?? null
        );
    }

    public function testAggregatingModifierUsesEquivalentLazySingleMiddlewarePipelineForColdAndCompiledRoutes(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([AggregatingModifierHandler::class]);

        self::assertSame([
            'class.middleware',
            'mapper.middleware',
            'method.middleware',
        ], $routes[0]->middlewareServices);
        self::assertSame([
            'mappings' => ['query', 'body'],
        ], $routes[0]->defaults);

        $response                                    = $this->createStub(ResponseInterface::class);
        [$coldContainer, $coldMapper, $coldPipeline] = $this->aggregatingPipeline($response);
        $coldCollector                               = new RecordingRouteCollector();
        (new RouteRegistrar())->register($coldCollector, $routes, $coldPipeline);

        self::assertSame(0, $coldContainer->getCalls);
        self::assertSame(['query', 'body'], $coldCollector->routes[0]->getOptions()['mappings']);
        $this->processRouteMiddleware($coldCollector);
        self::assertSame(1, $coldMapper->processCalls);

        $cacheFile = $this->createCacheFilePath();
        $cache     = $this->createCache($cacheFile);
        self::assertTrue($cache->save($routes));
        [$cachedContainer, $cachedMapper, $cachedPipeline] = $this->aggregatingPipeline($response);
        $cachedCollector                                   = new RecordingRouteCollector();
        self::assertTrue($cache->registerRoutes($cachedCollector, $cachedPipeline));

        self::assertSame(0, $cachedContainer->getCalls);
        self::assertSame($coldCollector->routes[0]->getOptions(), $cachedCollector->routes[0]->getOptions());
        $this->processRouteMiddleware($cachedCollector);
        self::assertSame(1, $cachedMapper->processCalls);
        self::assertSame($coldContainer->getCalls, $cachedContainer->getCalls);
    }

    public function testTreatsMalformedPayloadAsCacheMiss(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        file_put_contents(
            $cacheFile,
            <<<'PHP'
                <?php

                declare(strict_types=1);

                return [
                    'meta' => [],
                ];
                PHP
        );

        $cache = $this->createCache($cacheFile);

        self::assertFalse($cache->registerRoutes(new RecordingRouteCollector(), $this->pipelineFactory()));
    }

    #[DataProvider('corruptCacheFiles')]
    public function testTreatsCorruptCacheFileAsCacheMiss(string $content): void
    {
        $cacheFile = $this->createCacheFilePath();
        file_put_contents($cacheFile, $content);

        $collector = new RecordingRouteCollector();

        self::assertFalse($this->createCache($cacheFile)->registerRoutes($collector, $this->pipelineFactory()));
        self::assertSame([], $collector->routes);
    }

    /** @return iterable<string, array{string}> */
    public static function corruptCacheFiles(): iterable
    {
        yield 'non-array payload' => ['<?php return "broken";'];

        yield 'throwing payload' => ['<?php throw new RuntimeException("broken cache");'];

        yield 'syntax error' => ['<?php return [;'];

        yield 'current format without register callable' => [
            '<?php return ["format_version" => ' . RouteCacheGenerator::FORMAT_VERSION . ', "config_fingerprint" => "", "register" => "missing"];',
        ];
    }

    public function testIgnoresCompiledCacheWriteFailure(): void
    {
        $cacheFile          = $this->createDirectoryPath();
        mkdir($cacheFile, 0o775, true);

        $cache = $this->createCache($cacheFile);
        $cache->save([
            new RouteDefinition('/compiled', ['GET'], 'handler.service', 'process', [], 'compiled.route'),
        ]);

        self::assertTrue(is_dir($cacheFile));
    }

    public function testSaveAndRegisterRoutesWithDefaultsRoundTrip(): void
    {
        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);

        $cache->save([
            new RouteDefinition('/compiled-defaults', ['GET'], 'handler.service', 'process', [], 'compiled.defaults.route', [
                'foo' => 'bar',
                'num' => 42,
            ]),
        ]);

        $collector = new RecordingRouteCollector();
        self::assertTrue($cache->registerRoutes(
            $collector,
            $this->pipelineFactory()
        ));

        self::assertSame('bar', $collector->routes[0]->getOptions()['foo']);
        self::assertSame(42, $collector->routes[0]->getOptions()['num']);
    }

    public function testCachedRegistrationMatchesColdRegistrationSemantics(): void
    {
        $route = new RouteDefinition('/semantic', null, 'handler.service', 'process', ['mw.service'], '   ', [
            'existing'                                    => 'overridden',
            'nested'                                      => [
                'values' => ['first', 'second'],
            ],
            'sirix_routing_attributes.middleware_display' => 'default-overrides-display',
        ]);
        $configureRoute = static function($registeredRoute): void {
            $registeredRoute->setOptions([
                'existing' => 'preserved',
            ]);
        };
        $coldCollector = new RecordingRouteCollector($configureRoute);
        (new RouteRegistrar())->register($coldCollector, [$route], $this->pipelineFactory());

        $displayKey    = 'sirix_routing_attributes.middleware_display';
        $coldOptions   = $coldCollector->routes[0]->getOptions();
        $expectedValue = 'mw.service -> handler.service::process';
        self::assertSame($expectedValue, $coldOptions[$displayKey]);
        self::assertSame('overridden', $coldOptions['existing']);
        self::assertSame([
            'values' => ['first', 'second'],
        ], $coldOptions['nested']);

        $cacheFile          = $this->createCacheFilePath();
        $cache              = $this->createCache($cacheFile);
        self::assertTrue($cache->save([$route]));
        $cachedCollector = new RecordingRouteCollector($configureRoute);
        self::assertTrue($cache->registerRoutes($cachedCollector, $this->pipelineFactory()));

        $cachedOptions = $cachedCollector->routes[0]->getOptions();
        self::assertSame($expectedValue, $cachedOptions[$displayKey]);
        self::assertSame('overridden', $cachedOptions['existing']);
        self::assertSame([
            'values' => ['first', 'second'],
        ], $cachedOptions['nested']);

        self::assertSame($coldCollector->lastName, $cachedCollector->lastName);
        self::assertSame($coldCollector->routes[0]->getPath(), $cachedCollector->routes[0]->getPath());
        self::assertSame($coldCollector->routes[0]->getAllowedMethods(), $cachedCollector->routes[0]->getAllowedMethods());
        self::assertSame($coldCollector->routes[0]->getOptions(), $cachedCollector->routes[0]->getOptions());
    }

    public function testRejectsNonCacheCompatibleDefaults(): void
    {
        $resource = fopen('php://temp', 'r+');
        self::assertNotFalse($resource);

        try {
            foreach ([
                'closure'          => static fn (): null => null,
                'resource'         => $resource,
                'object'           => new stdClass(),
                'set_state_object' => new CacheDefaultWithSetState('not-supported'),
            ] as $type => $value) {
                try {
                    (new RouteCacheGenerator())->generate([
                        new RouteDefinition('/invalid-default', ['GET'], 'handler.service', 'process', [], 'invalid.default.route', [
                            'value' => $value,
                        ]),
                    ]);
                    self::fail(sprintf('Expected %s default to be rejected.', $type));
                } catch (InvalidConfigurationException $error) {
                    self::assertStringContainsString('cannot be compiled', $error->getMessage());
                }
            }
        } finally {
            fclose($resource);
        }
    }

    public function testRejectsRecursiveArrayDefaultsBeforeCacheGeneration(): void
    {
        $defaults = [
            'nested' => [],
        ];
        $defaults['nested']['parent'] = &$defaults;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('recursive array reference');

        (new RouteCacheGenerator())->generate([
            new RouteDefinition('/recursive-default', ['GET'], 'handler.service', 'process', [], 'recursive.default.route', [
                'value' => $defaults,
            ]),
        ]);
    }

    public function testAcceptsNestedListDefaults(): void
    {
        $generated = (new RouteCacheGenerator())->generate([
            new RouteDefinition('/list-default', ['GET'], 'handler.service', 'process', [], 'list.default.route', [
                'values' => ['first', 'second'],
            ]),
        ]);

        self::assertStringContainsString('list.default.route', $generated);
    }

    public function testAcceptsSiblingAliasesToTheSameNonRecursiveArray(): void
    {
        $shared = [
            'value' => 'shared',
        ];
        $defaults           = [];
        $defaults['first']  = &$shared;
        $defaults['second'] = &$shared;

        $generated = (new RouteCacheGenerator())->generate([
            new RouteDefinition('/shared-alias', ['GET'], 'handler.service', 'process', [], 'shared.alias.route', [
                'value' => $defaults,
            ]),
        ]);

        self::assertStringContainsString('shared.alias.route', $generated);
    }

    public function testGeneratesFloatDefaultsWithCanonicalPrecisionAndRestoresThePreviousSetting(): void
    {
        $previousSerializePrecision = ini_get('serialize_precision');
        ini_set('serialize_precision', '2');

        try {
            $generated = (new RouteCacheGenerator())->generate([
                new RouteDefinition('/float-default', ['GET'], 'handler.service', 'process', [], 'float.default.route', [
                    'finite'       => 1.2345678901234567,
                    'not_a_number' => NAN,
                    'positive'     => INF,
                    'negative'     => -INF,
                ]),
            ]);

            self::assertStringContainsString('1.2345678901234567', $generated);
            self::assertStringContainsString('NAN', $generated);
            self::assertStringContainsString('INF', $generated);
            self::assertSame('2', ini_get('serialize_precision'));
        } finally {
            if (false !== $previousSerializePrecision) {
                ini_set('serialize_precision', $previousSerializePrecision);
            }
        }
    }

    public function testRestoresSerializePrecisionWhenGenerationThrows(): void
    {
        $previousSerializePrecision = ini_get('serialize_precision');
        ini_set('serialize_precision', '2');

        try {
            try {
                (new RouteCacheGenerator())->generate([
                    new RouteDefinition('/invalid-default', ['GET'], 'handler.service', 'process', [], 'invalid.default.route', [
                        'value' => new stdClass(),
                    ]),
                ]);
                self::fail('Expected invalid default to be rejected.');
            } catch (InvalidConfigurationException) {
                self::assertSame('2', ini_get('serialize_precision'));
            }
        } finally {
            if (false !== $previousSerializePrecision) {
                ini_set('serialize_precision', $previousSerializePrecision);
            }
        }
    }

    private function createCache(
        string $cacheFile,
        string $configFingerprint = '',
        ?LoggerInterface $logger = null
    ): CompiledRouteRegistrarCache {
        return new CompiledRouteRegistrarCache(
            $cacheFile,
            new RouteCacheGenerator(),
            new RouteCacheStorage(),
            new RouteCacheLoader(),
            $configFingerprint,
            $logger
        );
    }

    private function writeArtifact(string $cacheFile, string $registerBody): void
    {
        file_put_contents($cacheFile, "<?php\n\nreturn [\n"
            . "    'format_version' => " . RouteCacheGenerator::FORMAT_VERSION . ",\n"
            . "    'config_fingerprint' => '',\n"
            . "    'register' => static function(\\" . RouteCollectorInterface::class . " \$collector, \$pipelineFactory): void {\n"
            . "        {$registerBody}\n"
            . "    },\n"
            . "];\n");
    }

    private function registerRoutes(CompiledRouteRegistrarCache $cache): RecordingRouteCollector
    {
        $collector = new RecordingRouteCollector();
        self::assertTrue($cache->registerRoutes($collector, $this->pipelineFactory()));

        return $collector;
    }

    private function processRouteMiddleware(RecordingRouteCollector $collector): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $handler  = new readonly class($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        $collector->routes[0]->getMiddleware()->process(
            $this->createStub(ServerRequestInterface::class),
            $handler
        );
    }

    private function routeHandlerService(): RequestHandlerInterface
    {
        $response = $this->createStub(ResponseInterface::class);

        return new readonly class($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }

    /** @param array<string, mixed> $services */
    private function pipelineFactory(array $services = []): MiddlewarePipelineFactory
    {
        return new MiddlewarePipelineFactory(
            new InMemoryContainer([
                'handler.service' => new TestMiddleware(),
                ...$services,
            ]),
            new ServiceMiddlewareResolver()
        );
    }

    /**
     * @return array{object{getCalls: int}, MiddlewareInterface&object{processCalls: int}, MiddlewarePipelineFactory}
     */
    private function aggregatingPipeline(ResponseInterface $response): array
    {
        $passThroughMiddleware = new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        };
        $mapperMiddleware      = new class implements MiddlewareInterface {
            public int $processCalls = 0;

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                ++$this->processCalls;

                return $handler->handle($request);
            }
        };
        $handlerService        = new readonly class($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
        $container             = new class($passThroughMiddleware, $mapperMiddleware, $handlerService) implements ContainerInterface {
            public int $getCalls = 0;

            public function __construct(
                private readonly MiddlewareInterface $passThroughMiddleware,
                private readonly MiddlewareInterface $mapperMiddleware,
                private readonly object $handlerService
            ) {}

            public function get(string $id): mixed
            {
                ++$this->getCalls;

                return match ($id) {
                    'class.middleware', 'method.middleware'     => $this->passThroughMiddleware,
                    'mapper.middleware'                         => $this->mapperMiddleware,
                    AggregatingModifierHandler::class           => $this->handlerService,
                    default                                     => throw new RuntimeException('Unexpected service: ' . $id),
                };
            }

            public function has(string $id): bool
            {
                return in_array($id, [
                    'class.middleware',
                    'method.middleware',
                    'mapper.middleware',
                    AggregatingModifierHandler::class,
                ], true);
            }
        };

        return [$container, $mapperMiddleware, new MiddlewarePipelineFactory($container, new ServiceMiddlewareResolver())];
    }

    private function createCacheFilePath(): string
    {
        return $this->cacheFiles[] = sys_get_temp_dir() . '/mezzio-routing-attributes-compiled-cache-' . uniqid('', true) . '.php';
    }

    private function createDirectoryPath(): string
    {
        return $this->cacheFiles[] = sys_get_temp_dir() . '/mezzio-routing-attributes-compiled-cache-dir-' . uniqid('', true);
    }

    private function assertSinglePreparedRowsArtifact(string $content): void
    {
        self::assertStringContainsString('$compiledMiddlewares', $content);
        self::assertStringContainsString('$middlewareDisplays', $content);
        self::assertStringContainsString('createUncachedFromSignature', $content);
        self::assertStringContainsString('RouteRegistrar::registerPreparedRows($collector, $compiledMiddlewares, $routeRows, $middlewareDisplays)', $content);
        self::assertStringNotContainsString('$collector->route(', $content);
        self::assertStringNotContainsString('$routeChunks', $content);
        self::assertStringNotContainsString('$serviceTable', $content);
        self::assertStringNotContainsString('$methodTable', $content);
        self::assertStringNotContainsString('$middlewareTable', $content);
        self::assertStringNotContainsString('$compiledSignatureTable', $content);
    }
}
