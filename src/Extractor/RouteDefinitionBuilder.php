<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Extractor;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidRouteDefinitionException;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use Sirix\Mezzio\Routing\Contracts\AggregatingRouteAttributeModifierInterface;
use Sirix\Mezzio\Routing\Contracts\MiddlewareSpecification;
use Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface;

use function array_column;
use function array_diff_key;
use function array_fill;
use function array_intersect_key;
use function count;
use function is_string;
use function strcasecmp;
use function trim;
use function usort;

/**
 * @internal
 */
final readonly class RouteDefinitionBuilder
{
    /**
     * @param array<string, int> $modifierPriorities modifier class => priority, higher runs earlier
     */
    public function __construct(
        private RouteAttributeReader $attributeReader,
        private RouteDataNormalizer $routeDataNormalizer,
        private array $modifierPriorities = []
    ) {}

    /**
     * @param ReflectionClass<object> $classReflection
     * @param non-empty-string        $className
     *
     * @return list<RouteDefinition>
     */
    public function buildForClass(ReflectionClass $classReflection, string $className): array
    {
        $routes     = [];
        $attributes = $this->attributeReader->forReflection($classReflection);
        // A class without route attributes registers nothing, so its modifiers must not fail extraction.
        if ([] === $attributes) {
            return [];
        }

        // A class-level route is served by its handler method, so that method's modifiers apply after the class ones.
        $handlerMethod = $this->routeDataNormalizer->resolveClassHandlerMethod($classReflection);
        // Modifiers apply from the class and the handler method only; anywhere else they would be dropped silently.
        foreach ($classReflection->getMethods() as $method) {
            if (0 !== strcasecmp($method->getName(), $handlerMethod)
                && [] !== $method->getAttributes(RouteAttributeModifierInterface::class, ReflectionAttribute::IS_INSTANCEOF)) {
                throw InvalidRouteDefinitionException::modifierOnNonHandlerMethod($method->class, $method->getName(), $handlerMethod);
            }
        }

        $modifiers     = $this->collectModifiers($classReflection, $className);
        // buildForClass() is public, so a direct caller may pass a class without the handler method.
        if ($classReflection->hasMethod($handlerMethod)) {
            $modifiers = $this->collectModifiers($classReflection->getMethod($handlerMethod), $className, $modifiers);
        }

        foreach ($attributes as $route) {
            $path = $this->routeDataNormalizer->normalizePath($className, $route->path);

            $routeMiddleware = $this->routeDataNormalizer->normalizeMiddlewareServices($className, $route->middleware);

            $routes[] = new RouteDefinition(
                $path,
                $this->routeDataNormalizer->normalizeMethods($className, $route->methods),
                $className,
                $handlerMethod,
                [
                    ...$routeMiddleware,
                    ...$this->sortByPriority($modifiers),
                ],
                $this->routeDataNormalizer->normalizeName($className, $route->name),
                $modifiers->defaults
            );
        }

        return $routes;
    }

    /**
     * @param ReflectionClass<object>|ReflectionMethod $reflection
     * @param non-empty-string                         $className
     */
    private function collectModifiers(
        ReflectionClass|ReflectionMethod $reflection,
        string $className,
        ?ModifierCollection $initialCollection = null
    ): ModifierCollection {
        $middleware               = [];
        $defaults                 = [];
        $uniqueMiddlewareServices = [];
        $owners                   = [];
        $priorities               = [];
        if ($initialCollection instanceof ModifierCollection) {
            $middleware               = $initialCollection->middlewareServices;
            $priorities               = [] === $initialCollection->middlewarePriorities
                ? array_fill(0, count($middleware), 0)
                : $initialCollection->middlewarePriorities;
            $defaults                 = $initialCollection->defaults;
            $uniqueMiddlewareServices = $initialCollection->uniqueMiddlewareServices;
            $owners                   = $initialCollection->defaultOwners;
        }

        foreach ($reflection->getAttributes(RouteAttributeModifierInterface::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $instance = $attribute->newInstance();
            $priority = $this->modifierPriorities[$instance::class] ?? 0;

            foreach ($instance->getMiddleware() as $service) {
                $middleware[] = $service;
                $priorities[] = $priority;
            }

            if (! $instance instanceof AggregatingRouteAttributeModifierInterface) {
                $modifierDefaults = $instance->getDefaults();
                foreach ($modifierDefaults as $key => $value) {
                    $owner = $owners[$key] ?? null;
                    if (null !== $owner && $owner !== $instance::class) {
                        throw InvalidRouteDefinitionException::conflictingModifierDefault(
                            $className,
                            (string) $key,
                            $owner,
                            $instance::class
                        );
                    }

                    $owners[$key] = $instance::class;
                }

                $defaults = [...$defaults, ...$modifierDefaults];

                continue;
            }

            // An aggregating modifier owns only the keys it adds; keys it removes lose their owner.
            $mergedDefaults = $instance->mergeDefaults($defaults);
            foreach (array_diff_key($mergedDefaults, $defaults) as $key => $value) {
                $owners[$key] ??= $instance::class;
            }

            $owners   = array_intersect_key($owners, $mergedDefaults);
            $defaults = $mergedDefaults;
            foreach ($instance->getUniqueMiddleware() as $key => $service) {
                $key     = $this->normalizeUniqueMiddlewareKey($className, $key);
                $service = $this->normalizeUniqueMiddlewareService($className, $service);
                if (isset($uniqueMiddlewareServices[$key])) {
                    if (! $this->middlewareServicesAreEquivalent($uniqueMiddlewareServices[$key], $service)) {
                        throw InvalidRouteDefinitionException::conflictingUniqueMiddleware($className, $key);
                    }

                    continue;
                }

                $uniqueMiddlewareServices[$key] = $service;
                $middleware[]                   = $service;
                $priorities[]                   = $priority;
            }
        }

        return new ModifierCollection(
            $this->routeDataNormalizer->normalizeMiddlewareServices($className, $middleware),
            $defaults,
            $uniqueMiddlewareServices,
            $owners,
            $this->prioritiesOfKeptEntries($middleware, $priorities)
        );
    }

    /**
     * Mirrors RouteDataNormalizer::normalizeMiddlewareServices(), which drops blank strings,
     * so priorities stay aligned with the normalized middleware list.
     *
     * @param list<mixed> $middleware
     * @param list<int>   $priorities
     *
     * @return list<int>
     */
    private function prioritiesOfKeptEntries(array $middleware, array $priorities): array
    {
        $kept = [];
        foreach ($middleware as $index => $service) {
            if (! is_string($service) || '' !== trim($service)) {
                $kept[] = $priorities[$index];
            }
        }

        return $kept;
    }

    /**
     * Stable sort of modifier middleware by configured priority, higher first.
     *
     * @return list<MiddlewareSpecification|non-empty-string>
     */
    private function sortByPriority(ModifierCollection $modifiers): array
    {
        if ([] === $this->modifierPriorities) {
            return $modifiers->middlewareServices;
        }

        $entries = [];
        foreach ($modifiers->middlewareServices as $index => $service) {
            $entries[] = [$service, $modifiers->middlewarePriorities[$index] ?? 0];
        }

        usort($entries, static fn (array $left, array $right): int => $right[1] <=> $left[1]);

        return array_column($entries, 0);
    }

    /**
     * @return non-empty-string
     */
    private function normalizeUniqueMiddlewareKey(string $className, mixed $key): string
    {
        if (! is_string($key)) {
            throw InvalidRouteDefinitionException::invalidUniqueMiddlewareKey($className);
        }

        $key = trim($key);
        if ('' === $key) {
            throw InvalidRouteDefinitionException::invalidUniqueMiddlewareKey($className);
        }

        return $key;
    }

    /**
     * @return MiddlewareSpecification|non-empty-string
     */
    private function normalizeUniqueMiddlewareService(string $className, mixed $service): MiddlewareSpecification|string
    {
        return $this->routeDataNormalizer->normalizeMiddlewareServices($className, [$service])[0];
    }

    /** @param MiddlewareSpecification|non-empty-string $first
     * @param MiddlewareSpecification|non-empty-string $second
     */
    private function middlewareServicesAreEquivalent(MiddlewareSpecification|string $first, MiddlewareSpecification|string $second): bool
    {
        if ($first instanceof MiddlewareSpecification && $second instanceof MiddlewareSpecification) {
            return $first->signature() === $second->signature();
        }

        return is_string($first) && is_string($second) && $first === $second;
    }
}
