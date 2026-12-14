<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use Mezzio\Router\Route;
use Mezzio\Router\RouteCollectorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Server\MiddlewareInterface;
use Sirix\Mezzio\Routing\Attributes\AttributeRouteProvider;
use Sirix\Mezzio\Routing\Attributes\Cache\NullRouteRegistrarCache;
use Sirix\Mezzio\Routing\Attributes\Discovery\NullDiscoveredClassesResolver;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractorInterface;
use Sirix\Mezzio\Routing\Attributes\MiddlewarePipelineFactory;
use Sirix\Mezzio\Routing\Attributes\RouteCollectorDelegator;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver;
use Sirix\Mezzio\Routing\Attributes\ServiceMiddlewareResolver;
use stdClass;

final class RouteCollectorDelegatorTest extends TestCase
{
    public function testRegistersRoutesViaAttributeProvider(): void
    {
        $middlewareContainer = $this->createMock(ContainerInterface::class);
        $extractor           = $this->createMock(AttributeRouteExtractorInterface::class);
        $collector           = $this->createMock(RouteCollectorInterface::class);

        $extractor
            ->expects(self::once())
            ->method('extract')
            ->with([TestMiddleware::class])
            ->willReturn([
                new RouteDefinition('/delegated', ['GET'], TestMiddleware::class, 'process', [], 'delegated.route'),
            ])
        ;

        $middlewareContainer
            ->expects(self::never())
            ->method('get')
        ;

        $collector
            ->expects(self::once())
            ->method('route')
            ->with(
                '/delegated',
                self::callback(static fn (mixed $registered): bool => $registered instanceof MiddlewareInterface),
                ['GET'],
                'delegated.route'
            )
            ->willReturnCallback(static fn (
                string $path,
                MiddlewareInterface $registered,
                ?array $methods,
                ?string $name
            ): Route => new Route('/delegated', $registered, ['GET'], 'delegated.route'))
        ;

        $provider = new AttributeRouteProvider(
            new RouteDefinitionResolver($extractor, new DuplicateRouteResolver(), new NullDiscoveredClassesResolver(), [TestMiddleware::class]),
            new MiddlewarePipelineFactory($middlewareContainer, new ServiceMiddlewareResolver()),
            new NullRouteRegistrarCache()
        );
        $container = $this->createMock(ContainerInterface::class);
        $container
            ->expects(self::once())
            ->method('get')
            ->with(AttributeRouteProvider::class)
            ->willReturn($provider)
        ;

        $result = (new RouteCollectorDelegator())(
            $container,
            RouteCollectorInterface::class,
            static fn () => $collector
        );

        self::assertSame($collector, $result);
    }

    public function testThrowsWhenCallbackDoesNotReturnRouteCollector(): void
    {
        $container = $this->createStub(ContainerInterface::class);

        $this->expectException(InvalidConfigurationException::class);

        (new RouteCollectorDelegator())(
            $container,
            RouteCollectorInterface::class,
            static fn (): object => new stdClass()
        );
    }
}
