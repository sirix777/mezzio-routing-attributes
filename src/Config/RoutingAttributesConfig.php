<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Config;

use Composer\InstalledVersions;
use Sirix\Mezzio\Routing\Attributes\DuplicateRouteResolver;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;

use function array_key_exists;
use function hash;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function ksort;
use function ltrim;
use function serialize;

/** @internal */
/**
 * @internal
 */
final readonly class RoutingAttributesConfig
{
    public const string DUPLICATE_STRATEGY_THROW                   = DuplicateRouteResolver::STRATEGY_THROW;
    public const string DUPLICATE_STRATEGY_IGNORE                  = DuplicateRouteResolver::STRATEGY_IGNORE;
    public const string CLASSIC_ROUTES_MIDDLEWARE_DISPLAY_UPSTREAM = 'upstream';
    public const string CLASSIC_ROUTES_MIDDLEWARE_DISPLAY_RESOLVED = 'resolved';
    public const string DISCOVERY_STRATEGY_TOKEN                   = 'token';
    public const string DISCOVERY_STRATEGY_PSR4                    = 'psr4';

    /**
     * @param list<non-empty-string>                    $classes
     * @param 'ignore'|'throw'                          $duplicateStrategy
     * @param 'resolved'|'upstream'                     $classicRoutesMiddlewareDisplay
     * @param list<non-empty-string>                    $discoveryPaths
     * @param 'psr4'|'token'                            $discoveryStrategy
     * @param array<non-empty-string, non-empty-string> $discoveryPsr4Mappings          namespace => path
     * @param array<non-empty-string, int>              $modifierPriorities             modifier class => priority, higher runs earlier
     */
    public function __construct(
        public array $classes,
        public string $duplicateStrategy,
        public bool $overrideMezzioRoutesListCommand,
        public string $classicRoutesMiddlewareDisplay,
        public bool $cacheEnabled,
        public ?string $cacheFile,
        public ?string $cacheRelease,
        public bool $discoveryEnabled,
        public array $discoveryPaths,
        public string $discoveryStrategy,
        public array $discoveryPsr4Mappings,
        public array $modifierPriorities = [],
        public bool $cacheWriteOnMiss = true
    ) {}

    public static function fromRootConfig(mixed $config): self
    {
        if (! is_array($config)) {
            throw InvalidConfigurationException::invalidConfigType($config);
        }

        $routingAttributesConfig = $config['routing_attributes'] ?? [];
        if (! is_array($routingAttributesConfig)) {
            throw InvalidConfigurationException::invalidRoutingAttributesType($routingAttributesConfig);
        }

        if (array_key_exists('handlers', $routingAttributesConfig)) {
            throw InvalidConfigurationException::removedIn2('routing_attributes.handlers');
        }

        $classes                         = (new ClassesConfigParser())->parse($routingAttributesConfig);
        $duplicateStrategy               = self::parseDuplicateStrategy($routingAttributesConfig);
        $overrideMezzioRoutesListCommand = self::parseOverrideMezzioRoutesListCommand($routingAttributesConfig);
        $classicRoutesMiddlewareDisplay  = self::parseClassicRoutesMiddlewareDisplay($routingAttributesConfig);
        $discovery                       = (new DiscoveryConfigParser())->parse($routingAttributesConfig);
        $cache                           = (new CacheConfigParser())->parse($routingAttributesConfig);

        return new self(
            classes: $classes,
            duplicateStrategy: $duplicateStrategy,
            overrideMezzioRoutesListCommand: $overrideMezzioRoutesListCommand,
            classicRoutesMiddlewareDisplay: $classicRoutesMiddlewareDisplay,
            cacheEnabled: $cache['enabled'],
            cacheFile: $cache['file'],
            cacheRelease: $cache['release'],
            discoveryEnabled: $discovery['enabled'],
            discoveryPaths: $discovery['paths'],
            discoveryStrategy: $discovery['strategy'],
            discoveryPsr4Mappings: $discovery['psr4Mappings'],
            modifierPriorities: self::parseModifierPriorities($routingAttributesConfig),
            cacheWriteOnMiss: $cache['write_on_miss']
        );
    }

    /**
     * A deterministic representation of configuration that can change generated routes.
     *
     * Cache location and route-list presentation settings are intentionally omitted: they
     * do not change the generated registrar. Lists retain their configured order because
     * route extraction and duplicate resolution are order-sensitive.
     */
    public function cacheFingerprint(): string
    {
        return $this->cacheFingerprintFor($this->installedPackageVersion());
    }

    /**
     * @internal exposed so tests can pin the package version; use cacheFingerprint()
     */
    public function cacheFingerprintFor(?string $packageVersion): string
    {
        $routeProducingConfig = [
            'classes'                          => $this->classes,
            'duplicate_strategy'               => $this->duplicateStrategy,
            'discovery_enabled'                => $this->discoveryEnabled,
            'discovery_paths'                  => $this->discoveryPaths,
            'discovery_strategy'               => $this->discoveryStrategy,
            'discovery_psr4_mappings'          => $this->discoveryPsr4Mappings,
            'cache_release'                    => $this->cacheRelease,
            // Generated artifacts call internal APIs, so any package update must invalidate them.
            'package_version'                  => $packageVersion,
        ];

        // Omitted when unset to keep the fingerprint shape stable for applications without priorities.
        if ([] !== $this->modifierPriorities) {
            $routeProducingConfig['modifier_priorities'] = $this->modifierPriorities;
        }

        return hash('sha256', serialize($routeProducingConfig));
    }

    /**
     * @param array<string, mixed> $routingAttributesConfig
     *
     * @return array<non-empty-string, int> key-sorted so that config order does not affect the fingerprint
     */
    private static function parseModifierPriorities(array $routingAttributesConfig): array
    {
        $configured = $routingAttributesConfig['modifier_priorities'] ?? [];
        if (! is_array($configured)) {
            throw InvalidConfigurationException::invalidModifierPrioritiesType($configured);
        }

        $priorities = [];
        foreach ($configured as $key => $priority) {
            $className = is_string($key) ? ltrim($key, '\\') : '';
            if ('' === $className) {
                throw InvalidConfigurationException::invalidModifierPriorityClass($key);
            }

            if (array_key_exists($className, $priorities)) {
                throw InvalidConfigurationException::duplicateModifierPriorityClass($className);
            }

            if (! is_int($priority)) {
                throw InvalidConfigurationException::invalidModifierPriorityValue($className, $priority);
            }

            $priorities[$className] = $priority;
        }

        ksort($priorities);

        return $priorities;
    }

    /**
     * @param array<string, mixed> $routingAttributesConfig
     *
     * @return 'ignore'|'throw'
     */
    private static function parseDuplicateStrategy(array $routingAttributesConfig): string
    {
        $strategy = $routingAttributesConfig['duplicate_strategy'] ?? self::DUPLICATE_STRATEGY_THROW;
        if (! in_array($strategy, [self::DUPLICATE_STRATEGY_THROW, self::DUPLICATE_STRATEGY_IGNORE], true)) {
            throw InvalidConfigurationException::invalidDuplicateStrategy($strategy);
        }

        return $strategy;
    }

    /**
     * @param array<string, mixed> $routingAttributesConfig
     */
    private static function parseOverrideMezzioRoutesListCommand(array $routingAttributesConfig): bool
    {
        $override = $routingAttributesConfig['override_mezzio_routes_list_command'] ?? false;
        if (! is_bool($override)) {
            throw InvalidConfigurationException::invalidMezzioRoutesListCommandOverride($override);
        }

        return $override;
    }

    /**
     * @param array<string, mixed> $routingAttributesConfig
     *
     * @return 'resolved'|'upstream'
     */
    private static function parseClassicRoutesMiddlewareDisplay(array $routingAttributesConfig): string
    {
        $routeListConfig = $routingAttributesConfig['route_list'] ?? [];
        if (! is_array($routeListConfig)) {
            throw InvalidConfigurationException::invalidRouteListType($routeListConfig);
        }

        $display = $routeListConfig['classic_routes_middleware_display'] ?? self::CLASSIC_ROUTES_MIDDLEWARE_DISPLAY_UPSTREAM;
        if (! in_array($display, [self::CLASSIC_ROUTES_MIDDLEWARE_DISPLAY_UPSTREAM, self::CLASSIC_ROUTES_MIDDLEWARE_DISPLAY_RESOLVED], true)) {
            throw InvalidConfigurationException::invalidClassicRoutesMiddlewareDisplay($display);
        }

        return $display;
    }

    private function installedPackageVersion(): ?string
    {
        $package = 'sirix/mezzio-routing-attributes';
        if (! InstalledVersions::isInstalled($package)) {
            return null;
        }

        return InstalledVersions::getReference($package) ?? InstalledVersions::getPrettyVersion($package);
    }
}
