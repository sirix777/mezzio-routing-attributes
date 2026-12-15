<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Config;

use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;

use function is_array;
use function is_bool;
use function is_string;

/**
 * @internal
 */
final readonly class CacheConfigParser
{
    /**
     * @param array<string, mixed> $routingAttributesConfig
     *
     * @return array{
     *     enabled: bool,
     *     file: ?string,
     *     release: ?string,
     *     write_on_miss: bool
     * }
     */
    public function parse(array $routingAttributesConfig): array
    {
        $cacheConfig = $routingAttributesConfig['cache'] ?? [];
        if (! is_array($cacheConfig)) {
            throw InvalidConfigurationException::invalidCacheType($cacheConfig);
        }

        $cacheEnabled = $cacheConfig['enabled'] ?? false;
        if (! is_bool($cacheEnabled)) {
            throw InvalidConfigurationException::invalidCacheEnabled($cacheEnabled);
        }

        $cacheFile    = null;
        $cacheRelease = null;
        $writeOnMiss  = true;
        if ($cacheEnabled) {
            $configuredCacheFile = $cacheConfig['file'] ?? null;
            if (! is_string($configuredCacheFile) || '' === $configuredCacheFile) {
                throw InvalidConfigurationException::invalidCacheFile($configuredCacheFile);
            }

            $cacheFile = $configuredCacheFile;

            $configuredCacheRelease = $cacheConfig['release'] ?? null;
            if (null !== $configuredCacheRelease && (! is_string($configuredCacheRelease) || '' === $configuredCacheRelease)) {
                throw InvalidConfigurationException::invalidCacheRelease($configuredCacheRelease);
            }

            $cacheRelease = $configuredCacheRelease;

            $writeOnMiss = $cacheConfig['write_on_miss'] ?? true;
            if (! is_bool($writeOnMiss)) {
                throw InvalidConfigurationException::invalidCacheWriteOnMiss($writeOnMiss);
            }
        }

        return [
            'enabled'       => $cacheEnabled,
            'file'          => $cacheFile,
            'release'       => $cacheRelease,
            'write_on_miss' => $writeOnMiss,
        ];
    }
}
