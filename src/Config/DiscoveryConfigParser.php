<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Config;

use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;

use function array_key_exists;
use function array_values;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function preg_match;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function trim;

/**
 * @internal
 */
final readonly class DiscoveryConfigParser
{
    /**
     * @param array<string, mixed> $routingAttributesConfig
     *
     * @return array{
     *     enabled: bool,
     *     paths: list<non-empty-string>,
     *     strategy: 'psr4'|'token',
     *     psr4Mappings: array<non-empty-string, non-empty-string>
     * }
     */
    public function parse(array $routingAttributesConfig): array
    {
        $discoveryConfig = $routingAttributesConfig['discovery'] ?? [];
        if (! is_array($discoveryConfig)) {
            throw InvalidConfigurationException::invalidDiscoveryType($discoveryConfig);
        }

        $discoveryEnabled = $discoveryConfig['enabled'] ?? false;
        if (! is_bool($discoveryEnabled)) {
            throw InvalidConfigurationException::invalidDiscoveryEnabled($discoveryEnabled);
        }

        // Checked even when discovery is disabled so a stale key never goes unnoticed.
        if (is_array($discoveryConfig['psr4'] ?? null) && array_key_exists('fallback_to_token', $discoveryConfig['psr4'])) {
            throw InvalidConfigurationException::removedIn2('routing_attributes.discovery.psr4.fallback_to_token');
        }

        $normalizedDiscoveryPaths        = [];
        $discoveryStrategy               = RoutingAttributesConfig::DISCOVERY_STRATEGY_TOKEN;
        $normalizedDiscoveryPsr4Mappings = [];

        if ($discoveryEnabled) {
            $discoveryPaths = $discoveryConfig['paths'] ?? [];
            if (! is_array($discoveryPaths)) {
                throw InvalidConfigurationException::invalidDiscoveryPaths($discoveryPaths);
            }

            foreach ($discoveryPaths as $index => $path) {
                if (! is_string($path) || '' === $path) {
                    throw InvalidConfigurationException::invalidDiscoveryPathEntry($index, $path);
                }
            }

            /** @var list<non-empty-string> $normalizedDiscoveryPaths */
            $normalizedDiscoveryPaths = array_values($discoveryPaths);

            $discoveryStrategy = $discoveryConfig['strategy'] ?? RoutingAttributesConfig::DISCOVERY_STRATEGY_TOKEN;
            if (! in_array($discoveryStrategy, [
                RoutingAttributesConfig::DISCOVERY_STRATEGY_TOKEN,
                RoutingAttributesConfig::DISCOVERY_STRATEGY_PSR4,
            ], true)) {
                throw InvalidConfigurationException::invalidDiscoveryStrategy($discoveryStrategy);
            }

            $psr4Config = $discoveryConfig['psr4'] ?? [];
            if (! is_array($psr4Config)) {
                throw InvalidConfigurationException::invalidDiscoveryPsr4Type($psr4Config);
            }

            $mappings = $psr4Config['mappings'] ?? [];
            if (! is_array($mappings)) {
                throw InvalidConfigurationException::invalidDiscoveryPsr4MappingsType($mappings);
            }

            $seenPaths = [];
            foreach ($mappings as $namespace => $path) {
                if (! is_string($namespace) || '' === trim($namespace, '\\')) {
                    throw InvalidConfigurationException::invalidDiscoveryPsr4MappingNamespace($namespace);
                }

                if (! is_string($path) || '' === trim($path, '/\\')) {
                    throw InvalidConfigurationException::invalidDiscoveryPsr4MappingPath($path);
                }

                // Same identifier rules as Psr4ClassNameResolver::isValidClassName().
                if (1 !== preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*$/', trim($namespace, '\\'))) {
                    throw InvalidConfigurationException::invalidDiscoveryPsr4MappingNamespaceFormat($namespace);
                }

                $normalizedPath = rtrim(str_replace('\\', '/', trim($path)), '/');
                if (isset($seenPaths[$normalizedPath])) {
                    throw InvalidConfigurationException::duplicateDiscoveryPsr4MappingPath($seenPaths[$normalizedPath], $namespace, $normalizedPath);
                }

                $seenPaths[$normalizedPath]                  = $namespace;
                $normalizedDiscoveryPsr4Mappings[$namespace] = $path;
            }

            if (RoutingAttributesConfig::DISCOVERY_STRATEGY_PSR4 === $discoveryStrategy && [] === $normalizedDiscoveryPsr4Mappings) {
                throw InvalidConfigurationException::missingDiscoveryPsr4Mappings();
            }

            if (RoutingAttributesConfig::DISCOVERY_STRATEGY_PSR4 === $discoveryStrategy) {
                $this->assertMappingsOverlapDiscoveryPaths($seenPaths, $normalizedDiscoveryPaths);
            }
        }

        return [
            'enabled'             => $discoveryEnabled,
            'paths'               => $normalizedDiscoveryPaths,
            'strategy'            => $discoveryStrategy,
            'psr4Mappings'        => $normalizedDiscoveryPsr4Mappings,
        ];
    }

    /**
     * Paths are compared as written, like discovered files, so a mapping that shares no directory with
     * discovery.paths can never match: typically a 1.x "path => namespace" entry or "./src" against "src".
     *
     * @param array<string, string> $mappingPaths   normalized path => namespace
     * @param list<string>          $discoveryPaths
     */
    private function assertMappingsOverlapDiscoveryPaths(array $mappingPaths, array $discoveryPaths): void
    {
        foreach ($mappingPaths as $mappingPath => $namespace) {
            foreach ($discoveryPaths as $discoveryPath) {
                $discoveryPath = rtrim(str_replace('\\', '/', trim($discoveryPath)), '/');
                if (str_starts_with($mappingPath . '/', $discoveryPath . '/') || str_starts_with($discoveryPath . '/', $mappingPath . '/')) {
                    continue 2;
                }
            }

            throw InvalidConfigurationException::discoveryPsr4MappingOutsideDiscoveryPaths((string) $namespace, (string) $mappingPath);
        }
    }
}
