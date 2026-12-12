<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Factory;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @internal
 */
final class OptionalLoggerResolver
{
    /**
     * Logging is optional: a missing, failing, or mistyped logger service never breaks route registration.
     */
    public static function resolve(ContainerInterface $container): ?LoggerInterface
    {
        if (! $container->has(LoggerInterface::class)) {
            return null;
        }

        try {
            $logger = $container->get(LoggerInterface::class);
        } catch (Throwable) {
            return null;
        }

        return $logger instanceof LoggerInterface ? $logger : null;
    }
}
