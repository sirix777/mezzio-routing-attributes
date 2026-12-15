<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Exception;

use function sprintf;

final class InvalidRouteDefinitionException extends InvalidConfigurationException
{
    /**
     * @internal
     */
    public static function emptyPath(string $className): self
    {
        return new self(sprintf(
            'Route path for class "%s" must be a non-empty string.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function emptyName(string $className): self
    {
        return new self(sprintf(
            'Route name for class "%s" must be a non-empty string when provided.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function invalidMethods(string $className): self
    {
        return new self(sprintf(
            'Route methods for class "%s" must contain at least one non-empty HTTP method when provided.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function invalidMiddlewareServices(string $className): self
    {
        return new self(sprintf(
            'Route middleware list for class "%s" must contain at least one non-empty service name when provided.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function invalidUniqueMiddlewareKey(string $className): self
    {
        return new self(sprintf(
            'Unique middleware keys for route class "%s" must be non-empty strings.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function conflictingUniqueMiddleware(string $className, string $key): self
    {
        return new self(sprintf(
            'Unique middleware key "%s" for route class "%s" identifies conflicting middleware services.',
            $key,
            $className
        ));
    }

    /**
     * @internal
     */
    public static function conflictingModifierDefault(string $className, string $key, string $firstModifier, string $secondModifier): self
    {
        return new self(sprintf(
            'Route class "%s" has conflicting route option "%s": it is set by modifier "%s" and by modifier "%s".'
            . ' Use distinct option keys, or make one modifier aggregate the other\'s value.',
            $className,
            $key,
            $firstModifier,
            $secondModifier
        ));
    }

    /**
     * @internal
     */
    public static function methodRouteNotSupported(string $className, string $methodName): self
    {
        return new self(sprintf(
            'Route attribute on method "%s::%s" is not supported: 2.0 supports class-level routes only. Move the route'
            . ' attribute to a PSR-15 handler or middleware class; see "Upgrading to 2.0" in the README.',
            $className,
            $methodName
        ));
    }

    /**
     * @internal
     */
    public static function modifierOnNonHandlerMethod(string $className, string $methodName, string $handlerMethod): self
    {
        return new self(sprintf(
            'Route modifier attribute on method "%s::%s" is not supported: modifiers apply only on the route class and its'
            . ' handler method %s(). Move the attribute to the class or to %s().',
            $className,
            $methodName,
            $handlerMethod,
            $handlerMethod
        ));
    }
}
