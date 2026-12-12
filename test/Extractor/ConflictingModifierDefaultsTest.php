<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidRouteDefinitionException;
use Sirix\Mezzio\Routing\Attributes\Extractor\MethodSignatureValidator;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteAttributeReader;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDataNormalizer;
use Sirix\Mezzio\Routing\Attributes\Extractor\RouteDefinitionBuilder;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AggregatingRemovesKeyHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\AggregatingReplacesPlainKeyHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingClassAndMethodModifiersHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingClassLevelRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingMethodModifiersHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\ConflictingModifiersWithoutRouteHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\DistinctModifierKeysHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PlainAfterAggregatingConflictHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\SameModifierOverrideHandler;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\SecondTestAttributeModifier;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\TestAttributeModifier;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\AttributeRouteExtractorBuilder;

use function strpos;

final class ConflictingModifierDefaultsTest extends TestCase
{
    #[Test]
    public function differentMethodModifiersConflict(): void
    {
        try {
            $this->defaults(ConflictingMethodModifiersHandler::class);
            self::fail('Expected InvalidRouteDefinitionException.');
        } catch (InvalidRouteDefinitionException $invalidRouteDefinitionException) {
            $message = $invalidRouteDefinitionException->getMessage();

            self::assertStringContainsString(ConflictingMethodModifiersHandler::class, $message);
            self::assertStringContainsString('"format"', $message);
            self::assertStringContainsString(TestAttributeModifier::class . '"', $message);
            self::assertStringContainsString(SecondTestAttributeModifier::class, $message);
            self::assertLessThan(
                strpos($message, SecondTestAttributeModifier::class),
                strpos($message, TestAttributeModifier::class . '"'),
            );
        }
    }

    #[Test]
    public function classAndMethodModifiersConflict(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);

        $this->defaults(ConflictingClassAndMethodModifiersHandler::class);
    }

    #[Test]
    public function sameModifierClassOverrides(): void
    {
        self::assertSame([
            'a' => 'method',
            'b' => 'second',
        ], $this->defaults(SameModifierOverrideHandler::class));
    }

    #[Test]
    public function distinctKeysAreKept(): void
    {
        self::assertSame([
            'x' => 1,
            'y' => 2,
        ], $this->defaults(DistinctModifierKeysHandler::class));
    }

    #[Test]
    public function plainModifierCannotOverwriteAggregatedKey(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);
        $this->expectExceptionMessage('"mappings"');

        $this->defaults(PlainAfterAggregatingConflictHandler::class);
    }

    #[Test]
    public function aggregatingModifierMayReplacePlainKey(): void
    {
        self::assertSame([
            'k' => 'aggregated',
        ], $this->defaults(AggregatingReplacesPlainKeyHandler::class));
    }

    #[Test]
    public function removedKeyMayBeWrittenAgain(): void
    {
        self::assertSame([
            'k' => 'second',
        ], $this->defaults(AggregatingRemovesKeyHandler::class));
    }

    #[Test]
    public function classLevelRouteModifiersConflict(): void
    {
        $this->expectException(InvalidRouteDefinitionException::class);

        AttributeRouteExtractorBuilder::create()->extract([ConflictingClassLevelRouteHandler::class]);
    }

    #[Test]
    public function classWithoutRoutesIgnoresConflictingModifiers(): void
    {
        self::assertSame([], AttributeRouteExtractorBuilder::create()->extract([ConflictingModifiersWithoutRouteHandler::class]));
    }

    #[Test]
    public function rememberedLegacyCollectionKeepsOwners(): void
    {
        $attributeReader = new RouteAttributeReader();
        $builder         = new RouteDefinitionBuilder(
            $attributeReader,
            new MethodSignatureValidator(),
            new RouteDataNormalizer()
        );

        /** @var ReflectionClass<object> $reflection */
        $reflection     = new ReflectionClass(ConflictingClassAndMethodModifiersHandler::class);
        $classModifiers = $builder->collectClassModifiers($reflection, ConflictingClassAndMethodModifiersHandler::class);
        $method         = $reflection->getMethod('index');

        $this->expectException(InvalidRouteDefinitionException::class);

        $builder->buildForMethodWithAttributes(
            $method,
            ConflictingClassAndMethodModifiersHandler::class,
            [],
            $attributeReader->forReflection($method),
            $classModifiers
        );
    }

    #[Test]
    public function legacyTupleKeysAreUnowned(): void
    {
        $attributeReader = new RouteAttributeReader();
        $builder         = new RouteDefinitionBuilder(
            $attributeReader,
            new MethodSignatureValidator(),
            new RouteDataNormalizer()
        );

        $reflection  = new ReflectionClass(ConflictingClassAndMethodModifiersHandler::class);
        $method      = $reflection->getMethod('index');
        $definitions = $builder->buildForMethodWithAttributes(
            $method,
            ConflictingClassAndMethodModifiersHandler::class,
            [],
            $attributeReader->forReflection($method),
            [[], [
                'format' => 'json',
            ]]
        );

        self::assertSame([
            'format' => 'csv',
        ], $definitions[0]->defaults);
    }

    /**
     * @param class-string $className
     *
     * @return array<string, mixed>
     */
    private function defaults(string $className): array
    {
        $routes = AttributeRouteExtractorBuilder::create(true)->extract([$className]);

        self::assertCount(1, $routes);

        return $routes[0]->defaults;
    }
}
