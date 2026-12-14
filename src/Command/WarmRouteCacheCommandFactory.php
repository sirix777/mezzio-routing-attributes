<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Command;

use Psr\Container\ContainerInterface;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteRegistrarCacheInterface;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\RouteCacheWarmer;
use Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver;

/**
 * @internal
 */
final class WarmRouteCacheCommandFactory
{
    public function __invoke(ContainerInterface $container): WarmRouteCacheCommand
    {
        $config = $container->get(RoutingAttributesConfig::class);

        if (null === $config->cacheFile) {
            return new WarmRouteCacheCommand(null, null);
        }

        return new WarmRouteCacheCommand(
            new RouteCacheWarmer(
                $config,
                $container->get(RouteDefinitionResolver::class),
                $container->get(RouteRegistrarCacheInterface::class)
            ),
            $config->cacheFile
        );
    }
}
