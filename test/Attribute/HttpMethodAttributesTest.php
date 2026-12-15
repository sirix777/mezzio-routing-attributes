<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Attribute;

use Attribute;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Sirix\Mezzio\Routing\Attributes\Attribute\Any;
use Sirix\Mezzio\Routing\Attributes\Attribute\Delete;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;
use Sirix\Mezzio\Routing\Attributes\Attribute\Patch;
use Sirix\Mezzio\Routing\Attributes\Attribute\Post;
use Sirix\Mezzio\Routing\Attributes\Attribute\Put;
use Sirix\Mezzio\Routing\Attributes\Attribute\Route;

class HttpMethodAttributesTest extends TestCase
{
    public function testGetAttribute(): void
    {
        $attribute = new Get('/health', 'health', [Post::class]);

        self::assertSame('/health', $attribute->path);
        self::assertSame(['GET'], $attribute->methods);
        self::assertSame('health', $attribute->name);
        self::assertSame([Post::class], $attribute->middleware);
    }

    public function testOtherHttpMethodAttributes(): void
    {
        self::assertSame(['POST'], (new Post('/path'))->methods);
        self::assertSame(['PUT'], (new Put('/path'))->methods);
        self::assertSame(['PATCH'], (new Patch('/path'))->methods);
        self::assertSame(['DELETE'], (new Delete('/path'))->methods);
        self::assertNull((new Any('/path'))->methods);
    }

    /** @param class-string $attributeClass */
    #[DataProvider('routeAttributeClasses')]
    public function testRouteAttributesTargetClassesOnly(string $attributeClass): void
    {
        $flags = (new ReflectionClass($attributeClass))->getAttributes(Attribute::class)[0]->newInstance()->flags;

        self::assertSame(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE, $flags);
    }

    /** @return iterable<string, array{class-string}> */
    public static function routeAttributeClasses(): iterable
    {
        foreach ([Route::class, Get::class, Post::class, Put::class, Patch::class, Delete::class, Any::class] as $class) {
            yield $class => [$class];
        }
    }
}
