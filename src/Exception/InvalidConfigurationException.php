<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Exception;

use InvalidArgumentException;
use Mezzio\Router\RouteCollectorInterface;

use function get_debug_type;
use function sprintf;
use function var_export;

/**
 * Base exception for invalid package configuration and compiled cache payloads.
 */
class InvalidConfigurationException extends InvalidArgumentException
{
    /**
     * @internal
     */
    public static function invalidConfigType(mixed $config): self
    {
        return new self(sprintf(
            'Configuration service "config" must be an array; received %s.',
            get_debug_type($config)
        ));
    }

    /**
     * @internal
     */
    public static function invalidRoutingAttributesType(mixed $routingAttributesConfig): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes" must be an array; received %s.',
            get_debug_type($routingAttributesConfig)
        ));
    }

    /**
     * @internal
     */
    public static function invalidClassesConfiguration(mixed $classes): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.classes" must be an array; received %s.',
            get_debug_type($classes)
        ));
    }

    /**
     * @internal
     */
    public static function invalidClassEntry(int|string $index, mixed $className): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.classes" must contain non-empty strings; received %s at index "%s".',
            get_debug_type($className),
            (string) $index
        ));
    }

    /**
     * @internal
     */
    public static function invalidDuplicateStrategy(mixed $strategy): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.duplicate_strategy" must be one of "throw" or "ignore"; received %s.',
            get_debug_type($strategy)
        ));
    }

    /**
     * @internal
     */
    public static function removedIn2(string $option): self
    {
        return new self(sprintf(
            'Configuration key "%s" was removed in 2.0; see the README section "Upgrading to 2.0".',
            $option
        ));
    }

    /**
     * @internal
     */
    public static function invalidModifierPrioritiesType(mixed $priorities): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.modifier_priorities" must be an array; received %s.',
            get_debug_type($priorities)
        ));
    }

    /**
     * @internal
     */
    public static function invalidModifierPriorityClass(int|string $key): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.modifier_priorities" must be keyed by non-empty modifier class names; received key %s.',
            var_export($key, true)
        ));
    }

    /**
     * @internal
     */
    public static function duplicateModifierPriorityClass(string $className): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.modifier_priorities" lists modifier class "%s" more than once.',
            $className
        ));
    }

    /**
     * @internal
     */
    public static function invalidModifierPriorityValue(string $className, mixed $priority): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.modifier_priorities" must map modifier class "%s" to an integer; received %s.',
            $className,
            get_debug_type($priority)
        ));
    }

    /**
     * @internal
     */
    public static function invalidRouteListType(mixed $routeList): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.route_list" must be an array; received %s.',
            get_debug_type($routeList)
        ));
    }

    /**
     * @internal
     */
    public static function invalidClassicRoutesMiddlewareDisplay(mixed $display): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.route_list.classic_routes_middleware_display" must be one of "upstream" or "resolved"; received %s.',
            get_debug_type($display)
        ));
    }

    /**
     * @internal
     */
    public static function invalidMezzioRoutesListCommandOverride(mixed $override): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.override_mezzio_routes_list_command" must be a boolean; received %s.',
            get_debug_type($override)
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheType(mixed $cacheConfig): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.cache" must be an array; received %s.',
            get_debug_type($cacheConfig)
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheEnabled(mixed $enabled): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.cache.enabled" must be a boolean; received %s.',
            get_debug_type($enabled)
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheFile(mixed $file): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.cache.file" must be a non-empty string when cache is enabled; received %s.',
            get_debug_type($file)
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheWriteOnMiss(mixed $writeOnMiss): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.cache.write_on_miss" must be a boolean; received %s.',
            get_debug_type($writeOnMiss)
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheRelease(mixed $release): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.cache.release" must be a non-empty string when provided; received %s.',
            get_debug_type($release)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryType(mixed $discovery): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery" must be an array; received %s.',
            get_debug_type($discovery)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryEnabled(mixed $enabled): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.enabled" must be a boolean; received %s.',
            get_debug_type($enabled)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPaths(mixed $paths): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.paths" must be an array; received %s.',
            get_debug_type($paths)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryStrategy(mixed $strategy): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.strategy" must be one of "token" or "psr4"; received %s.',
            get_debug_type($strategy)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPsr4Type(mixed $psr4): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4" must be an array; received %s.',
            get_debug_type($psr4)
        ));
    }

    /**
     * @internal
     */
    public static function missingDiscoveryPsr4Mappings(): self
    {
        return new self(
            'Configuration key "routing_attributes.discovery.psr4.mappings" must be a non-empty array when strategy is "psr4".'
        );
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPsr4MappingsType(mixed $mappings): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" must be an array; received %s.',
            get_debug_type($mappings)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPsr4MappingPath(mixed $path): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" must map non-empty string paths to namespaces ("namespace" => "path"); received %s as path.',
            get_debug_type($path)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPsr4MappingNamespace(int|string $namespace): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" must use non-empty string namespaces as keys ("namespace" => "path"); received %s as namespace.',
            get_debug_type($namespace)
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPsr4MappingNamespaceFormat(string $namespace): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" has key "%s", which is not a valid PHP namespace. Since 2.0 mappings are "namespace" => "path" (Composer autoload.psr-4 orientation); if this is a 1.x "path" => "namespace" entry, swap key and value.',
            $namespace
        ));
    }

    /**
     * @internal
     */
    public static function discoveryPsr4MappingOutsideDiscoveryPaths(string $namespace, string $path): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" maps namespace "%s" to path "%s", which is neither inside nor around any of "routing_attributes.discovery.paths", so it can never match. Write both in the same form (paths are compared as written); if this is a 1.x "path" => "namespace" entry, swap key and value.',
            $namespace,
            $path
        ));
    }

    /**
     * @internal
     */
    public static function duplicateDiscoveryPsr4MappingPath(string $first, string $second, string $path): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.psr4.mappings" maps both namespace "%s" and namespace "%s" to path "%s"; each path may be mapped by only one namespace.',
            $first,
            $second,
            $path
        ));
    }

    /**
     * @internal
     */
    public static function invalidDiscoveryPathEntry(int|string $index, mixed $path): self
    {
        return new self(sprintf(
            'Configuration key "routing_attributes.discovery.paths" must contain non-empty strings; received %s at index "%s".',
            get_debug_type($path),
            (string) $index
        ));
    }

    /**
     * @internal
     */
    public static function missingDiscoveryPath(string $path): self
    {
        return new self(sprintf(
            'Configured discovery path does not exist or is not a directory: "%s".',
            $path
        ));
    }

    /**
     * @internal
     */
    public static function invalidCachePayload(string $reason): self
    {
        return new self(sprintf(
            'Route cache payload is invalid: %s.',
            $reason
        ));
    }

    /**
     * @internal
     */
    public static function invalidCacheDefault(string $path, string $key, string $valueType): self
    {
        return new self(sprintf(
            'Route default "%s" for path "%s" cannot be compiled: %s is not recursively scalar, null, or array.',
            $key,
            $path,
            $valueType
        ));
    }

    /**
     * @internal
     */
    public static function recursiveCacheDefault(string $path, string $key): self
    {
        return new self(sprintf(
            'Route default "%s" for path "%s" cannot be compiled because it contains a recursive array reference.',
            $key,
            $path
        ));
    }

    /**
     * @internal
     */
    public static function invalidRouteCollectorCallbackReturn(mixed $collector): self
    {
        return new self(sprintf(
            'Route collector delegator expected callback to return %s; received %s.',
            RouteCollectorInterface::class,
            get_debug_type($collector)
        ));
    }
}
