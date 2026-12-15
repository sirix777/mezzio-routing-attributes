<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidRouteDefinitionException;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractor;
use Sirix\Mezzio\Routing\Attributes\Extractor\ClassEligibilityValidator;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteAttributeReader;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDataNormalizer;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDefinitionBuilder;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\BothInterfacesClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ClassRouteWithoutHandlerMethod;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingHandleDefaultsClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingUniqueMiddlewareClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\HandleModifierClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\InheritedHandleClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MiddlewareModifierB;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MixedCaseHandleModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ModifierOnHelperMethodHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\OverriddenHandleClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ProcessModifierClassRouteMiddleware;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\UniqueMiddlewareClassRouteHandler;

final class ClassRouteHandlerModifiersTest extends TestCase
{
    #[Test]
    public function handleModifiersFollowClassModifiers(): void
    {
        $route = $this->route(HandleModifierClassRouteHandler::class);

        self::assertSame(['class.mw', 'handle.mw'], $route->middlewareServices);
        self::assertSame([
            'a' => 'handle',
        ], $route->defaults);
    }

    #[Test]
    public function processModifiersApplyToMiddlewareClassRoute(): void
    {
        self::assertSame(['process.mw'], $this->route(ProcessModifierClassRouteMiddleware::class)->middlewareServices);
    }

    #[Test]
    public function bothInterfacesRejectProcessModifiers(): void
    {
        // handle() serves the route, so a modifier on process() would be silently dropped.
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage(BothInterfacesClassRouteHandler::class . '::process');

        $this->route(BothInterfacesClassRouteHandler::class);
    }

    #[Test]
    public function handlerMethodNameIsCaseInsensitive(): void
    {
        self::assertSame(['handle.mw'], $this->route(MixedCaseHandleModifierHandler::class)->middlewareServices);
    }

    #[Test]
    public function modifierOnNonHandlerMethodFails(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage(ModifierOnHelperMethodHandler::class . '::helper');
        $this->expectExceptionMessage('handle()');

        $this->route(ModifierOnHelperMethodHandler::class);
    }

    #[Test]
    public function inheritedHandleContributesParentModifiers(): void
    {
        self::assertSame(['parent.mw'], $this->route(InheritedHandleClassRouteHandler::class)->middlewareServices);
    }

    #[Test]
    public function overriddenHandleDropsParentModifiers(): void
    {
        self::assertSame([], $this->route(OverriddenHandleClassRouteHandler::class)->middlewareServices);
    }

    #[Test]
    public function differentModifiersClaimingOneKeyAcrossClassAndHandleFail(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);

        $this->route(ConflictingHandleDefaultsClassRouteHandler::class);
    }

    #[Test]
    public function equalUniqueMiddlewareOnClassAndHandleCollapses(): void
    {
        self::assertSame(['auth.mw'], $this->route(UniqueMiddlewareClassRouteHandler::class)->middlewareServices);
    }

    #[Test]
    public function differentUniqueMiddlewareOnClassAndHandleFails(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);

        $this->route(ConflictingUniqueMiddlewareClassRouteHandler::class);
    }

    #[Test]
    public function prioritiesOrderClassAndHandlerModifiers(): void
    {
        self::assertSame(['handle.mw', 'class.mw'], $this->route(HandleModifierClassRouteHandler::class, [
            MiddlewareModifierB::class => 10,
        ])->middlewareServices);
    }

    #[Test]
    public function directBuildForClassWithoutHandlerMethodKeepsClassModifiers(): void
    {
        $builder = new RouteDefinitionBuilder(new RouteAttributeReader(), new RouteDataNormalizer());

        /** @var ReflectionClass<object> $reflection */
        $reflection = new ReflectionClass(ClassRouteWithoutHandlerMethod::class);
        $routes     = $builder->buildForClass($reflection, ClassRouteWithoutHandlerMethod::class);

        self::assertSame(['class.mw'], $routes[0]->middlewareServices);
    }

    /**
     * @param class-string                 $className
     * @param array<non-empty-string, int> $priorities
     */
    private function route(string $className, array $priorities = []): RouteDefinition
    {
        $extractor = new AttributeRouteExtractor(
            new ClassEligibilityValidator(),
            new RouteAttributeReader(),
            new RouteDefinitionBuilder(
                new RouteAttributeReader(),
                new RouteDataNormalizer(),
                $priorities
            )
        );

        $routes = $extractor->extract([$className]);
        self::assertCount(1, $routes);

        return $routes[0];
    }
}
