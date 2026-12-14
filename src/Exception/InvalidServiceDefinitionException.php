<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Exception;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Contracts\MiddlewareFactoryInterface;

use function sprintf;

final class InvalidServiceDefinitionException extends InvalidConfigurationException
{
    /**
     * @internal
     */
    public static function invalidMiddlewareServiceType(string $serviceName, string $actualType): self
    {
        return new self(sprintf(
            'Container service "%s" must implement %s or %s; received %s.',
            $serviceName,
            MiddlewareInterface::class,
            RequestHandlerInterface::class,
            $actualType
        ));
    }

    /**
     * @internal
     */
    public static function invalidMiddlewareFactoryServiceType(string $serviceName, string $actualType): self
    {
        return new self(sprintf(
            'Container service "%s" must implement %s; received %s.',
            $serviceName,
            MiddlewareFactoryInterface::class,
            $actualType
        ));
    }
}
