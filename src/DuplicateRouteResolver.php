<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Mezzio\Router\Route;
use Psr\Log\LoggerInterface;
use Sirix\Mezzio\Routing\Attributes\Exception\DuplicateRouteDefinitionException;
use Throwable;

use function array_map;
use function implode;
use function strtoupper;

/**
 * @internal
 */
final readonly class DuplicateRouteResolver
{
    public const string STRATEGY_THROW  = 'throw';
    public const string STRATEGY_IGNORE = 'ignore';

    /**
     * @param self::STRATEGY_IGNORE|self::STRATEGY_THROW $strategy
     */
    public function __construct(private string $strategy = self::STRATEGY_THROW, private ?LoggerInterface $logger = null) {}

    /**
     * @param list<RouteDefinition> $routes
     *
     * @return list<RouteDefinition>
     */
    public function resolve(array $routes): array
    {
        $filtered     = [];
        $names        = [];
        $routesByPath = [];

        foreach ($routes as $route) {
            $name = $this->effectiveName($route);
            if (isset($names[$name])) {
                if (self::STRATEGY_THROW === $this->strategy) {
                    throw DuplicateRouteDefinitionException::duplicateName($name);
                }

                $this->logIgnored('name', $route, $name, $names[$name]);

                continue;
            }

            $overlappingRoute = $this->findOverlappingRoute($route, $routesByPath[$route->path] ?? []);
            if ($overlappingRoute instanceof RouteDefinition) {
                if (self::STRATEGY_THROW === $this->strategy) {
                    throw DuplicateRouteDefinitionException::duplicatePathAndMethods(
                        $route->path,
                        $this->methodsToDebugString($route->methods)
                    );
                }

                $this->logIgnored('path_and_methods', $route, $name, $overlappingRoute);

                continue;
            }

            $names[$name] = $route;

            $routesByPath[$route->path][] = $route;
            $filtered[]                   = $route;
        }

        return $filtered;
    }

    private function effectiveName(RouteDefinition $route): string
    {
        $name = RouteRegistrar::normalizeRouteName($route->name);
        if (null !== $name) {
            return $name;
        }

        // Mezzio preserves method order and uppercases methods before generating the name.
        return null === $route->methods
            ? $route->path
            : $route->path . '^' . implode(Route::HTTP_METHOD_SEPARATOR, array_map(strtoupper(...), $route->methods));
    }

    /**
     * @param list<RouteDefinition> $existingRoutes
     */
    private function findOverlappingRoute(RouteDefinition $route, array $existingRoutes): ?RouteDefinition
    {
        foreach ($existingRoutes as $existingRoute) {
            if ($this->methodsOverlap($route->methods, $existingRoute->methods)) {
                return $existingRoute;
            }
        }

        return null;
    }

    private function logIgnored(string $reason, RouteDefinition $route, string $name, RouteDefinition $keptRoute): void
    {
        try {
            $this->logger?->warning('Ignored duplicate attribute route.', [
                'reason'       => $reason,
                'path'         => $route->path,
                'methods'      => $this->methodsToDebugString($route->methods),
                'name'         => $name,
                'handler'      => $route->handlerService . '::' . $route->handlerMethod,
                'kept_handler' => $keptRoute->handlerService . '::' . $keptRoute->handlerMethod,
            ]);
        } catch (Throwable) {
            // Logging is optional and must never interfere with route registration.
        }
    }

    /**
     * @param null|list<non-empty-string> $leftMethods
     * @param null|list<non-empty-string> $rightMethods
     */
    private function methodsOverlap(?array $leftMethods, ?array $rightMethods): bool
    {
        if (null === $leftMethods || null === $rightMethods) {
            return true;
        }

        foreach ($leftMethods as $leftMethod) {
            foreach ($rightMethods as $rightMethod) {
                if (strtoupper($leftMethod) === strtoupper($rightMethod)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param null|list<non-empty-string> $methods
     */
    private function methodsToDebugString(?array $methods): string
    {
        if (null === $methods) {
            return 'ANY';
        }

        return implode(',', $methods);
    }
}
