<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractor;
use Sirix\Mezzio\Routing\Attributes\Extractor\ClassEligibilityValidator;
use Sirix\Mezzio\Routing\Attributes\Extractor\MethodSignatureValidator;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteAttributeReader;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDataNormalizer;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDefinitionBuilder;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AggregatingTestAttributeModifier;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\BlankMiddlewarePriorityHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MiddlewareModifierA;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MiddlewareModifierB;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PrioritizedClassRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PrioritizedModifiersHandler;

final class ModifierPrioritiesTest extends TestCase
{
    private const array DECLARATION_ORDER = ['route.mw', 'class.a', 'method.b1', 'method.b2', 'mapper.unique'];

    #[Test]
    public function noPrioritiesKeepDeclarationOrder(): void
    {
        self::assertSame(self::DECLARATION_ORDER, $this->middleware([]));
    }

    #[Test]
    public function higherMethodModifierRunsBeforeClassModifier(): void
    {
        self::assertSame(
            ['route.mw', 'method.b1', 'method.b2', 'class.a', 'mapper.unique'],
            $this->middleware([
                MiddlewareModifierB::class => 10,
            ]),
        );
    }

    #[Test]
    public function aggregatingUniqueMiddlewareFollowsItsModifier(): void
    {
        self::assertSame(
            ['route.mw', 'method.b1', 'method.b2', 'mapper.unique', 'class.a'],
            $this->middleware([
                MiddlewareModifierB::class              => 10,
                AggregatingTestAttributeModifier::class => 5,
            ]),
        );
    }

    #[Test]
    public function negativePriorityRunsAfterUnlisted(): void
    {
        self::assertSame(
            ['route.mw', 'method.b1', 'method.b2', 'mapper.unique', 'class.a'],
            $this->middleware([
                MiddlewareModifierA::class => -1,
            ]),
        );
    }

    #[Test]
    public function equalPrioritiesKeepDeclarationOrder(): void
    {
        self::assertSame(self::DECLARATION_ORDER, $this->middleware([
            MiddlewareModifierA::class              => 10,
            MiddlewareModifierB::class              => 10,
            AggregatingTestAttributeModifier::class => 10,
        ]));
    }

    #[Test]
    public function defaultsAreNotAffected(): void
    {
        self::assertSame(
            $this->route(PrioritizedModifiersHandler::class, [])->defaults,
            $this->route(PrioritizedModifiersHandler::class, [
                MiddlewareModifierB::class              => 10,
                AggregatingTestAttributeModifier::class => 5,
            ])->defaults,
        );
    }

    #[Test]
    public function classLevelRouteIsSorted(): void
    {
        self::assertSame(
            ['b', 'a'],
            $this->route(PrioritizedClassRouteHandler::class, [
                MiddlewareModifierB::class => 1,
            ], false)->middlewareServices,
        );
    }

    #[Test]
    public function blankEntryKeepsPrioritiesAligned(): void
    {
        self::assertSame(
            ['b', 'a'],
            $this->route(BlankMiddlewarePriorityHandler::class, [
                MiddlewareModifierB::class => 1,
            ])->middlewareServices,
        );
        self::assertSame(
            ['a', 'b'],
            $this->route(BlankMiddlewarePriorityHandler::class, [
                MiddlewareModifierA::class => 1,
            ])->middlewareServices,
        );
    }

    #[Test]
    public function legacyTupleEntriesHavePriorityZero(): void
    {
        $attributeReader = new RouteAttributeReader();
        $builder         = $this->builder([
            MiddlewareModifierB::class => 10,
        ]);
        $method          = (new ReflectionClass(PrioritizedModifiersHandler::class))->getMethod('index');

        $definitions = $builder->buildForMethodWithAttributes(
            $method,
            PrioritizedModifiersHandler::class,
            [],
            $attributeReader->forReflection($method),
            [['legacy.mw'], []]
        );

        self::assertSame(
            ['route.mw', 'method.b1', 'method.b2', 'legacy.mw', 'mapper.unique'],
            $definitions[0]->middlewareServices,
        );
    }

    /**
     * @param array<non-empty-string, int> $priorities
     *
     * @return list<mixed>
     */
    private function middleware(array $priorities): array
    {
        return $this->route(PrioritizedModifiersHandler::class, $priorities)->middlewareServices;
    }

    /**
     * @param class-string                 $className
     * @param array<non-empty-string, int> $priorities
     */
    private function route(string $className, array $priorities, bool $allowCallable = true): RouteDefinition
    {
        $extractor = new AttributeRouteExtractor(
            new ClassEligibilityValidator($allowCallable),
            new RouteAttributeReader(),
            $this->builder($priorities)
        );

        $routes = $extractor->extract([$className]);
        self::assertCount(1, $routes);

        return $routes[0];
    }

    /**
     * @param array<non-empty-string, int> $priorities
     */
    private function builder(array $priorities): RouteDefinitionBuilder
    {
        return new RouteDefinitionBuilder(
            new RouteAttributeReader(),
            new MethodSignatureValidator(),
            new RouteDataNormalizer(),
            null,
            $priorities
        );
    }
}
