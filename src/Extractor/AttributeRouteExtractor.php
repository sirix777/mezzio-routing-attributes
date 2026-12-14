<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Extractor;

use ReflectionClass;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidRouteDefinitionException;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;

/**
 * @internal
 */
final readonly class AttributeRouteExtractor implements AttributeRouteExtractorInterface
{
    public function __construct(
        private ClassEligibilityValidator $classEligibilityValidator,
        private RouteAttributeReader $routeAttributeReader,
        private RouteDefinitionBuilder $routeDefinitionBuilder
    ) {}

    /**
     * @param list<string> $classes
     *
     * @return list<RouteDefinition>
     */
    public function extract(array $classes): array
    {
        $routes = [];

        foreach ($classes as $index => $className) {
            $this->classEligibilityValidator->assertClassExists($className, $index);

            /** @var class-string<object> $className */
            $reflection = new ReflectionClass($className);

            foreach ($reflection->getMethods() as $method) {
                if ($this->routeAttributeReader->hasRouteAttributes($method)) {
                    throw InvalidRouteDefinitionException::methodRouteNotSupported($method->class, $method->getName());
                }
            }

            $this->classEligibilityValidator->assertMiddlewareClass($className);

            foreach ($this->routeDefinitionBuilder->buildForClass($reflection, $className) as $route) {
                $routes[] = $route;
            }
        }

        return $routes;
    }
}
