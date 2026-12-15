<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Factory;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;

/**
 * @internal
 */
final class DuplicateRouteResolverFactory
{
    public function __invoke(ContainerInterface $container): DuplicateRouteResolver
    {
        $config = $container->get(RoutingAttributesConfig::class);

        return $this->createFromStrategy($config->duplicateStrategy, OptionalLoggerResolver::resolve($container));
    }

    /**
     * @param 'ignore'|'throw' $strategy
     */
    public function createFromStrategy(string $strategy, ?LoggerInterface $logger = null): DuplicateRouteResolver
    {
        return new DuplicateRouteResolver($strategy, $logger);
    }
}
