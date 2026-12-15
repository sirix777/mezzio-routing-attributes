<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use Laminas\ServiceManager\ServiceManager;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\ConfigProvider;
use Sirix\Mezzio\Routing\Attributes\Discovery\DiscoveredClassesResolverInterface;
use Sirix\Mezzio\Routing\Attributes\Discovery\NullDiscoveredClassesResolver;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractorInterface;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\BlankMiddlewarePriorityHandler;

use function glob;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;

final class RouteDefinitionResolverTest extends TestCase
{
    public function testMergesUniqueConfiguredAndDiscoveredClassesBeforeExtraction(): void
    {
        $extractor = $this->createMock(AttributeRouteExtractorInterface::class);
        $extractor
            ->expects(self::once())
            ->method('extract')
            ->with(['ConfiguredRoute', 'SharedRoute', 'DiscoveredRoute'])
            ->willReturn([])
        ;
        $discoveredClassesResolver = $this->createMock(DiscoveredClassesResolverInterface::class);
        $discoveredClassesResolver
            ->expects(self::once())
            ->method('resolve')
            ->willReturn(['SharedRoute', 'DiscoveredRoute'])
        ;

        $routes = (new RouteDefinitionResolver(
            $extractor,
            new DuplicateRouteResolver(),
            $discoveredClassesResolver,
            ['ConfiguredRoute', 'SharedRoute']
        ))->resolve();

        self::assertSame([], $routes);
    }

    public function testResolveAppliesDuplicateStrategy(): void
    {
        $extractor = $this->createStub(AttributeRouteExtractorInterface::class);
        $route     = new RouteDefinition('/route', ['GET'], 'handler', 'process', []);
        $extractor->method('extract')->willReturn([$route, $route]);

        $routes = (new RouteDefinitionResolver(
            $extractor,
            new DuplicateRouteResolver('ignore'),
            new NullDiscoveredClassesResolver(),
            ['ConfiguredRoute']
        ))->resolve();

        self::assertSame([$route], $routes);
    }

    public function testResolverIsAContainerService(): void
    {
        $container = new ServiceManager((new ConfigProvider())->getDependencies());
        $container->setService('config', [
            'routing_attributes' => [
                'classes' => [BlankMiddlewarePriorityHandler::class],
            ],
        ]);

        $resolver = $container->get(RouteDefinitionResolver::class);
        $routes   = $resolver->resolve();

        self::assertInstanceOf(RouteDefinitionResolver::class, $resolver);
        self::assertCount(1, $routes);
        self::assertSame(BlankMiddlewarePriorityHandler::class, $routes[0]->handlerService);
        self::assertSame('handle', $routes[0]->handlerMethod);
    }

    public function testResolveDoesNotTouchCompiledCache(): void
    {
        $dir  = sys_get_temp_dir() . '/routing-attributes-resolver-' . uniqid('', true);
        $file = $dir . '/routes.php';
        mkdir($dir);
        $container = new ServiceManager((new ConfigProvider())->getDependencies());
        $container->setService('config', [
            'routing_attributes' => [
                'classes' => [BlankMiddlewarePriorityHandler::class],
                'cache'   => [
                    'enabled' => true,
                    'file'    => $file,
                ],
            ],
        ]);

        $container->get(RouteDefinitionResolver::class)->resolve();

        self::assertSame([], glob($dir . '/*'));
        rmdir($dir);
    }
}
