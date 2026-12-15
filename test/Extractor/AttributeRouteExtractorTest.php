<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidMiddlewareClassException;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidRouteDefinitionException;
use Sirix\Mezzio\Routing\Contracts\MiddlewareSpecification;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AggregatingModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AmbiguousSpecificationSignatureHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\BlankUniqueMiddlewareKeyHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingSpecificationUniqueMiddlewareHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingStringAndSpecificationUniqueMiddlewareHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingStringUniqueMiddlewareHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\CountingAttributeModifier;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\DuplicateOrdinaryModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\DuplicateSpecificationUniqueMiddlewareHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\InheritedMethodRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MethodRouteOnPsr15Handler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MethodRouteWithClassModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MultipleAggregatingModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\NotMiddleware;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\NumericUniqueMiddlewareKeyHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PingHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PingRequestHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PlainClassWithMethodRoute;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\RepeatableClassRouteWithClassModifierHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\RouteOnHandleMethodHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\StackedHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\StackFirstMiddleware;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\StackSecondMiddleware;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\UntrimmedMiddlewareHandler;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\AttributeRouteExtractorBuilder;

final class AttributeRouteExtractorTest extends TestCase
{
    public function testExtractsClassLevelRouteAttributes(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();
        $routes    = $extractor->extract([PingHandler::class]);

        self::assertCount(2, $routes);

        self::assertSame('/ping', $routes[0]->path);
        self::assertSame(['GET'], $routes[0]->methods);
        self::assertSame('ping', $routes[0]->name);
        self::assertSame(PingHandler::class, $routes[0]->handlerService);
        self::assertSame('process', $routes[0]->handlerMethod);
        self::assertSame([], $routes[0]->middlewareServices);

        self::assertSame('/ping', $routes[1]->path);
        self::assertSame(['POST'], $routes[1]->methods);
        self::assertSame('ping.create', $routes[1]->name);
        self::assertSame(PingHandler::class, $routes[1]->handlerService);
        self::assertSame('process', $routes[1]->handlerMethod);
        self::assertSame([], $routes[1]->middlewareServices);
    }

    public function testRejectsRouteAttributeOnMethodOfPsr15Class(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage(MethodRouteOnPsr15Handler::class . '::list');

        AttributeRouteExtractorBuilder::create()->extract([MethodRouteOnPsr15Handler::class]);
    }

    public function testRejectsRouteAttributeOnHandleMethod(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage(RouteOnHandleMethodHandler::class . '::handle');

        AttributeRouteExtractorBuilder::create()->extract([RouteOnHandleMethodHandler::class]);
    }

    public function testRejectsInheritedMethodRouteAttribute(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('InheritedMethodRouteParent::list');

        AttributeRouteExtractorBuilder::create()->extract([InheritedMethodRouteHandler::class]);
    }

    public function testInheritedMethodRouteMessagePointsToUpgradeGuide(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('Upgrading to 2.0');

        AttributeRouteExtractorBuilder::create()->extract([InheritedMethodRouteHandler::class]);
    }

    public function testRejectsMethodRouteOnClassThatIsNotPsr15BeforeNotMiddlewareCheck(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage(PlainClassWithMethodRoute::class . '::list');

        AttributeRouteExtractorBuilder::create()->extract([PlainClassWithMethodRoute::class]);
    }

    public function testTrimsClassRouteMiddleware(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([UntrimmedMiddlewareHandler::class]);

        self::assertSame(['x'], $routes[0]->middlewareServices);
    }

    public function testThrowsForNonExistentClass(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();

        $this->expectException(InvalidMiddlewareClassException::class);

        $extractor->extract(['Foo\Bar\MissingClass']);
    }

    public function testThrowsForEmptyConfiguredClassEntry(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();

        $this->expectException(InvalidMiddlewareClassException::class);

        $extractor->extract(['']);
    }

    public function testThrowsForClassThatIsNotMiddleware(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();

        $this->expectException(InvalidMiddlewareClassException::class);

        $extractor->extract([NotMiddleware::class]);
    }

    public function testExtractsRequestHandlerRouteAttributes(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();
        $routes    = $extractor->extract([PingRequestHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame('/ping-handler', $routes[0]->path);
        self::assertSame(['GET'], $routes[0]->methods);
        self::assertSame('ping.handler', $routes[0]->name);
        self::assertSame(PingRequestHandler::class, $routes[0]->handlerService);
        self::assertSame('handle', $routes[0]->handlerMethod);
        self::assertSame([], $routes[0]->middlewareServices);
    }

    public function testExtractsConfiguredMiddlewareStackFromAttribute(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();
        $routes    = $extractor->extract([StackedHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame('/stacked', $routes[0]->path);
        self::assertSame(
            [
                StackFirstMiddleware::class,
                StackSecondMiddleware::class,
            ],
            $routes[0]->middlewareServices
        );
    }

    public function testAppliesClassAndHandleModifierAttributesToClassRoute(): void
    {
        $extractor = AttributeRouteExtractorBuilder::create();
        $routes    = $extractor->extract([MethodRouteWithClassModifierHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame('/method-modifier', $routes[0]->path);
        self::assertSame('handle', $routes[0]->handlerMethod);
        self::assertSame(
            [
                'route.middleware',
                'class.modifier',
                'method.modifier',
            ],
            $routes[0]->middlewareServices
        );
        self::assertCount(3, $routes[0]->defaults);
        self::assertSame('method', $routes[0]->defaults['scope']);
        self::assertTrue($routes[0]->defaults['classOnly']);
        self::assertSame(1, $routes[0]->defaults['methodOnly']);
    }

    public function testCollectsClassModifierAttributesOnceForRepeatableClassRoutes(): void
    {
        CountingAttributeModifier::$instances = 0;

        $extractor = AttributeRouteExtractorBuilder::create();
        $routes    = $extractor->extract([RepeatableClassRouteWithClassModifierHandler::class]);

        self::assertCount(2, $routes);
        self::assertSame(1, CountingAttributeModifier::$instances);
        self::assertSame(['counting.modifier'], $routes[0]->middlewareServices);
        self::assertSame(['counting.modifier'], $routes[1]->middlewareServices);
        self::assertSame([
            'counting' => true,
        ], $routes[0]->defaults);
        self::assertSame([
            'counting' => true,
        ], $routes[1]->defaults);
    }

    public function testAggregatesClassAndMethodModifierDefaultsAndDeduplicatesKeyedMiddleware(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([AggregatingModifierHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame([
            'class.middleware',
            'mapper.middleware',
            'method.middleware',
        ], $routes[0]->middlewareServices);
        self::assertSame([
            'mappings' => ['query', 'body'],
        ], $routes[0]->defaults);
    }

    public function testDoesNotDeduplicateMiddlewareFromOrdinaryModifiers(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([DuplicateOrdinaryModifierHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame([
            'ordinary.duplicate',
            'ordinary.duplicate',
        ], $routes[0]->middlewareServices);
    }

    public function testPreservesClassAndMethodOrderForMultipleAggregatingModifiers(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([MultipleAggregatingModifierHandler::class]);

        self::assertCount(1, $routes);
        self::assertSame([
            'mapper.middleware',
            'validator.middleware',
        ], $routes[0]->middlewareServices);
        self::assertSame([
            'mappings' => ['query', 'body', 'headers'],
        ], $routes[0]->defaults);
    }

    public function testRejectsConflictingStringUniqueMiddleware(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('conflicting middleware services');

        AttributeRouteExtractorBuilder::create()->extract([ConflictingStringUniqueMiddlewareHandler::class]);
    }

    /** @param class-string $handler */
    #[DataProvider('invalidUniqueMiddlewareKeyHandlers')]
    public function testRejectsInvalidUniqueMiddlewareKey(string $handler): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('Unique middleware keys for route class "' . $handler . '" must be non-empty strings.');

        AttributeRouteExtractorBuilder::create()->extract([$handler]);
    }

    /** @return iterable<string, array{class-string}> */
    public static function invalidUniqueMiddlewareKeyHandlers(): iterable
    {
        yield 'blank key' => [BlankUniqueMiddlewareKeyHandler::class];

        // PHP turns the numeric string key into an int.
        yield 'numeric key' => [NumericUniqueMiddlewareKeyHandler::class];
    }

    public function testRejectsStringAndSpecificationForTheSameUniqueMiddlewareKey(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('conflicting middleware services');

        AttributeRouteExtractorBuilder::create()->extract([ConflictingStringAndSpecificationUniqueMiddlewareHandler::class]);
    }

    public function testDeduplicatesEquivalentUniqueMiddlewareSpecifications(): void
    {
        $routes = AttributeRouteExtractorBuilder::create()->extract([DuplicateSpecificationUniqueMiddlewareHandler::class]);

        self::assertCount(1, $routes[0]->middlewareServices);
        self::assertInstanceOf(MiddlewareSpecification::class, $routes[0]->middlewareServices[0]);
        self::assertSame('mapper.factory', $routes[0]->middlewareServices[0]->factory);
        self::assertSame([
            'mode' => 'strict',
        ], $routes[0]->middlewareServices[0]->arguments);
    }

    public function testRejectsSpecificationsWithAnAmbiguousMatchingSignature(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('conflicting middleware services');

        AttributeRouteExtractorBuilder::create()->extract([AmbiguousSpecificationSignatureHandler::class]);
    }

    public function testRejectsConflictingSpecificationUniqueMiddleware(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('conflicting middleware services');

        AttributeRouteExtractorBuilder::create()->extract([ConflictingSpecificationUniqueMiddlewareHandler::class]);
    }
}
