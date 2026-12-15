<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Factory;

use Psr\Container\ContainerInterface;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\Discovery\DiscoveredClassesResolverInterface;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractorInterface;
use Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver;

/**
 * @internal
 */
final class RouteDefinitionResolverFactory
{
    public function __invoke(ContainerInterface $container): RouteDefinitionResolver
    {
        return new RouteDefinitionResolver(
            $container->get(AttributeRouteExtractorInterface::class),
            $container->get(DuplicateRouteResolver::class),
            $container->get(DiscoveredClassesResolverInterface::class),
            $container->get(RoutingAttributesConfig::class)->classes
        );
    }
}
