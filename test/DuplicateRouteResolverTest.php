<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use Mezzio\Router\RouteCollector;
use Mezzio\Router\RouterInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\AttributeRouteProvider;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;
use Sirix\Mezzio\Routing\Attributes\Exception\DuplicateRouteDefinitionException;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;

final class DuplicateRouteResolverTest extends TestCase
{
    public function testThrowsOnDuplicateNameWithThrowStrategy(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_THROW);

        $this->expectException(DuplicateRouteDefinitionException::class);

        $resolver->resolve([
            new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same'),
            new RouteDefinition('/two', ['GET'], 'service.b', 'handle', [], 'same'),
        ]);
    }

    public function testSkipsDuplicatesWithIgnoreStrategy(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE);

        $resolved = $resolver->resolve([
            new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same'),
            new RouteDefinition('/one', ['GET'], 'service.b', 'handle', [], 'same'),
            new RouteDefinition('/two', ['POST'], 'service.c', 'handle', [], 'other'),
        ]);

        self::assertCount(2, $resolved);
        self::assertSame('/one', $resolved[0]->path);
        self::assertSame('/two', $resolved[1]->path);
    }

    public function testThrowsOnDuplicatePathAndMethodsWithThrowStrategy(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_THROW);

        $this->expectException(DuplicateRouteDefinitionException::class);

        $resolver->resolve([
            new RouteDefinition('/same', ['GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['GET'], 'service.b', 'handle', [], 'route.b'),
        ]);
    }

    public function testSkipsDuplicatePathAndMethodsWithIgnoreStrategy(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE);

        $resolved = $resolver->resolve([
            new RouteDefinition('/same', ['GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['GET'], 'service.b', 'handle', [], 'route.b'),
            new RouteDefinition('/same', ['POST'], 'service.c', 'handle', [], 'route.c'),
        ]);

        self::assertCount(2, $resolved);
        self::assertSame('route.a', $resolved[0]->name);
        self::assertSame('route.c', $resolved[1]->name);
    }

    public function testTreatsMethodOrderAndCaseAsSameSignature(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_THROW);

        $this->expectException(DuplicateRouteDefinitionException::class);

        $resolver->resolve([
            new RouteDefinition('/same', ['post', 'GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['GET', 'POST'], 'service.b', 'handle', [], 'route.b'),
        ]);
    }

    public function testSkipsAnyRouteThatOverlapsASpecificMethod(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE);

        $resolved = $resolver->resolve([
            new RouteDefinition('/same', null, 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['GET'], 'service.b', 'handle', [], 'route.b'),
            new RouteDefinition('/same', null, 'service.c', 'handle', [], 'route.c'),
        ]);

        self::assertCount(1, $resolved);
        self::assertSame('route.a', $resolved[0]->name);
    }

    public function testThrowsWhenAnyRouteOverlapsASpecificMethod(): void
    {
        $resolver = new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_THROW);

        $this->expectException(DuplicateRouteDefinitionException::class);

        $resolver->resolve([
            new RouteDefinition('/same', ['GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', null, 'service.b', 'handle', [], 'route.b'),
        ]);
    }

    public function testSkipsLaterRouteWhenMethodSetsOverlapAndRegistersWithMezzioCollector(): void
    {
        $resolved = (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE))->resolve([
            new RouteDefinition('/same', ['GET', 'POST'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['POST'], 'service.b', 'handle', [], 'route.b'),
        ]);

        $router     = $this->createStub(RouterInterface::class);
        $collector  = new RouteCollector($router);
        $middleware = new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        };

        foreach ($resolved as $route) {
            $collector->route($route->path, $middleware, $route->methods, $route->name);
        }

        self::assertCount(1, $collector->getRoutes());
        self::assertSame('route.a', $collector->getRoutes()[0]->getName());
    }

    public function testIgnoredDuplicateNameLogsWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Ignored duplicate attribute route.', [
            'reason'       => 'name',
            'path'         => '/two',
            'methods'      => 'GET',
            'name'         => 'same',
            'handler'      => 'service.b::handle',
            'kept_handler' => 'service.a::handle',
        ]);

        (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE, $logger))->resolve([
            new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same'),
            new RouteDefinition('/two', ['GET'], 'service.b', 'handle', [], 'same'),
        ]);
    }

    public function testIgnoredDuplicatePathLogsWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Ignored duplicate attribute route.', [
            'reason'       => 'path_and_methods',
            'path'         => '/same',
            'methods'      => 'GET',
            'name'         => 'route.b',
            'handler'      => 'service.b::handle',
            'kept_handler' => 'service.a::handle',
        ]);

        (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE, $logger))->resolve([
            new RouteDefinition('/same', ['GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/same', ['GET'], 'service.b', 'handle', [], 'route.b'),
        ]);
    }

    public function testLoggerFailureDoesNotPreventIgnoringDuplicate(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->willThrowException(new RuntimeException('Logger failed.'));
        $kept = new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same');

        $routes = (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE, $logger))->resolve([
            $kept,
            new RouteDefinition('/two', ['GET'], 'service.b', 'handle', [], 'same'),
        ]);

        self::assertSame([$kept], $routes);
    }

    public function testKeptHandlerIsTheOverlappedRoute(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'Ignored duplicate attribute route.',
            self::callback(static fn (array $context): bool => 'service.c::handle' === $context['handler']
                && 'service.b::handle' === $context['kept_handler'])
        );

        (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_IGNORE, $logger))->resolve([
            new RouteDefinition('/x', ['GET'], 'service.a', 'handle', [], 'route.a'),
            new RouteDefinition('/x', ['POST'], 'service.b', 'handle', [], 'route.b'),
            new RouteDefinition('/x', ['POST'], 'service.c', 'handle', [], 'route.c'),
        ]);
    }

    public function testThrowStrategyDoesNotLog(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        $this->expectException(DuplicateRouteDefinitionException::class);

        (new DuplicateRouteResolver(DuplicateRouteResolver::STRATEGY_THROW, $logger))->resolve([
            new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same'),
            new RouteDefinition('/two', ['GET'], 'service.b', 'handle', [], 'same'),
        ]);
    }

    public function testDuplicateStrategyConstantsKeepTheirValues(): void
    {
        self::assertSame('throw', DuplicateRouteResolver::STRATEGY_THROW);
        self::assertSame('ignore', DuplicateRouteResolver::STRATEGY_IGNORE);
        self::assertSame(DuplicateRouteResolver::STRATEGY_THROW, RoutingAttributesConfig::DUPLICATE_STRATEGY_THROW);
        self::assertSame(DuplicateRouteResolver::STRATEGY_IGNORE, RoutingAttributesConfig::DUPLICATE_STRATEGY_IGNORE);
        self::assertSame(DuplicateRouteResolver::STRATEGY_THROW, AttributeRouteProvider::DUPLICATE_STRATEGY_THROW);
        self::assertSame(DuplicateRouteResolver::STRATEGY_IGNORE, AttributeRouteProvider::DUPLICATE_STRATEGY_IGNORE);
    }
}
