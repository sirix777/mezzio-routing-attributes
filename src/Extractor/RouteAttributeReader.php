<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Extractor;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use Sirix\Mezzio\Routing\Attributes\Attribute\Route;

/**
 * @internal
 */
final class RouteAttributeReader
{
    /**
     * Does not instantiate the attributes, so a route attribute on a method is detected
     * before PHP rejects its target.
     */
    public function hasRouteAttributes(ReflectionMethod $method): bool
    {
        return [] !== $method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF);
    }

    /**
     * @param ReflectionClass<object> $reflection
     *
     * @return list<Route>
     */
    public function forReflection(ReflectionClass $reflection): array
    {
        $attributes = [];

        foreach ($reflection->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            /** @var Route $route */
            $route        = $attribute->newInstance();
            $attributes[] = $route;
        }

        return $attributes;
    }
}
