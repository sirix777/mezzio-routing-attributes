<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteRegistrarCacheInterface;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;

/**
 * @internal
 */
final class AttributeRouteProviderFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function __invoke(ContainerInterface $container): AttributeRouteProvider
    {
        $config = $container->get(RoutingAttributesConfig::class);

        return new AttributeRouteProvider(
            $container->get(RouteDefinitionResolver::class),
            $container->get(MiddlewarePipelineFactory::class),
            $container->get(RouteRegistrarCacheInterface::class),
            writeOnMiss: $config->cacheWriteOnMiss
        );
    }
}
