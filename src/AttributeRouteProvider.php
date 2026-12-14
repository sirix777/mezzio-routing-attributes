<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Mezzio\Router\RouteCollectorInterface;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteRegistrarCacheInterface;

/**
 * @internal
 */
final readonly class AttributeRouteProvider
{
    public function __construct(
        private RouteDefinitionResolver $routeDefinitionResolver,
        private MiddlewarePipelineFactory $middlewarePipelineFactory,
        private RouteRegistrarCacheInterface $routeRegistrarCache,
        private RouteRegistrar $routeRegistrar = new RouteRegistrar(),
        private bool $writeOnMiss = true
    ) {}

    public function registerRoutes(RouteCollectorInterface $collector): void
    {
        if ($this->routeRegistrarCache->registerRoutes($collector, $this->middlewarePipelineFactory)) {
            return;
        }

        $routes = $this->routeDefinitionResolver->resolve();
        if ($this->writeOnMiss) {
            $this->routeRegistrarCache->save($routes);
        }

        $this->routeRegistrar->register($collector, $routes, $this->middlewarePipelineFactory);
    }
}
