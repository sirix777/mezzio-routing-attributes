<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidServiceDefinitionException;

use function get_debug_type;

/**
 * @internal
 */
final class ServiceMiddlewareResolver
{
    public function resolve(string $serviceName, mixed $service, string $methodName): MiddlewareInterface
    {
        if ($service instanceof MiddlewareInterface && 'process' === $methodName) {
            return $service;
        }

        if ($service instanceof RequestHandlerInterface && 'handle' === $methodName) {
            return new RequestHandlerMiddleware($service);
        }

        throw InvalidServiceDefinitionException::invalidMiddlewareServiceType($serviceName, get_debug_type($service));
    }
}
