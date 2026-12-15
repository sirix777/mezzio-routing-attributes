<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Config;

use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidConfigurationException;

use function hash;
use function serialize;
use function var_export;

final class RoutingAttributesConfigTest extends TestCase
{
    public function testParsesValidConfiguration(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'            => ['App\Handler\PingHandler'],
                'duplicate_strategy' => 'ignore',
                'cache'              => [
                    'enabled' => true,
                    'file'    => '/tmp/routes.php',
                ],
                'discovery'          => [
                    'enabled' => true,
                    'paths'   => ['/app/src/Handler'],
                ],
            ],
        ]);

        self::assertSame(['App\Handler\PingHandler'], $config->classes);
        self::assertSame('ignore', $config->duplicateStrategy);
        self::assertFalse($config->overrideMezzioRoutesListCommand);
        self::assertSame('upstream', $config->classicRoutesMiddlewareDisplay);
        self::assertTrue($config->cacheEnabled);
        self::assertSame('/tmp/routes.php', $config->cacheFile);
        self::assertNull($config->cacheRelease);
        self::assertTrue($config->discoveryEnabled);
        self::assertSame(['/app/src/Handler'], $config->discoveryPaths);
        self::assertSame('token', $config->discoveryStrategy);
        self::assertSame([], $config->discoveryPsr4Mappings);
    }

    public function testUsesDefaultsWhenOptionalKeysMissing(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes' => [],
            ],
        ]);

        self::assertSame([], $config->classes);
        self::assertSame('throw', $config->duplicateStrategy);
        self::assertFalse($config->overrideMezzioRoutesListCommand);
        self::assertSame('upstream', $config->classicRoutesMiddlewareDisplay);
        self::assertFalse($config->cacheEnabled);
        self::assertNull($config->cacheFile);
        self::assertFalse($config->discoveryEnabled);
        self::assertSame([], $config->discoveryPaths);
        self::assertSame('token', $config->discoveryStrategy);
        self::assertSame([], $config->discoveryPsr4Mappings);
    }

    public function testCacheFingerprintChangesForRouteProducingConfigurationButNotCacheLocation(): void
    {
        $base = [
            'routing_attributes' => [
                'classes' => ['App\Handler\PingHandler'],
                'cache'   => [
                    'enabled' => true,
                    'file'    => '/cache/first.php',
                ],
            ],
        ];
        $sameRoutesDifferentLocation                                        = $base;
        $sameRoutesDifferentLocation['routing_attributes']['cache']['file'] = '/cache/second.php';
        $changedRoutes                                                      = $base;
        $changedRoutes['routing_attributes']['duplicate_strategy']          = 'ignore';

        self::assertSame(
            RoutingAttributesConfig::fromRootConfig($base)->cacheFingerprint(),
            RoutingAttributesConfig::fromRootConfig($sameRoutesDifferentLocation)->cacheFingerprint()
        );
        self::assertNotSame(
            RoutingAttributesConfig::fromRootConfig($base)->cacheFingerprint(),
            RoutingAttributesConfig::fromRootConfig($changedRoutes)->cacheFingerprint()
        );
    }

    public function testCacheFingerprintChangesWhenDeploymentReleaseChanges(): void
    {
        $releaseOne = [
            'routing_attributes' => [
                'classes' => ['App\Handler\PingHandler'],
                'cache'   => [
                    'enabled' => true,
                    'file'    => '/cache/routes.php',
                    'release' => 'release-1',
                ],
            ],
        ];
        $releaseTwo                                           = $releaseOne;
        $releaseTwo['routing_attributes']['cache']['release'] = 'release-2';

        self::assertNotSame(
            RoutingAttributesConfig::fromRootConfig($releaseOne)->cacheFingerprint(),
            RoutingAttributesConfig::fromRootConfig($releaseTwo)->cacheFingerprint()
        );
    }

    public function testCacheFingerprintSupportsNonUtf8ConfiguredPaths(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'discovery' => [
                    'enabled' => true,
                    'paths'   => ["/tmp/\xff"],
                ],
                'cache'     => [
                    'enabled' => true,
                    'file'    => '/tmp/routes.php',
                ],
            ],
        ]);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $config->cacheFingerprint());
    }

    public function testThrowsWhenRootConfigIsInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig('invalid');
    }

    public function testThrowsWhenConfiguredCacheReleaseIsEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes' => [],
                'cache'   => [
                    'enabled' => true,
                    'file'    => '/tmp/routes.php',
                    'release' => '',
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $routingAttributes
     */
    #[DataProvider('removedOptions')]
    public function testRemovedOptionsThrow(array $routingAttributes, string $option): void
    {
        try {
            RoutingAttributesConfig::fromRootConfig([
                'routing_attributes' => [
                    'classes' => [],
                    ...$routingAttributes,
                ],
            ]);
            self::fail('Expected InvalidConfigurationException.');
        } catch (InvalidConfigurationException $exception) {
            self::assertStringContainsString($option, $exception->getMessage());
            self::assertStringContainsString('was removed in 2.0', $exception->getMessage());
            self::assertStringContainsString('Upgrading to 2.0', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function removedOptions(): iterable
    {
        foreach ([[
            'mode' => 'psr15',
        ], [
            'mode' => 'callable',
        ], [], null] as $i => $handlers) {
            yield 'handlers ' . $i => [[
                'handlers' => $handlers,
            ], 'routing_attributes.handlers'];
        }

        foreach ([true, false, null] as $value) {
            foreach ([true, false] as $enabled) {
                yield 'fallback_to_token ' . var_export($value, true) . ' enabled ' . var_export($enabled, true) => [
                    [
                        'discovery' => [
                            'enabled' => $enabled,
                            'paths'   => ['/app/src'],
                            'psr4'    => [
                                'fallback_to_token' => $value,
                            ],
                        ],
                    ],
                    'routing_attributes.discovery.psr4.fallback_to_token',
                ];
            }
        }
    }

    public function testZeroXOptionsAreNoLongerSpecial(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'                 => [],
                'lazy_service_resolution' => true,
                'discovery'               => [
                    'enabled'         => false,
                    'class_map_cache' => [
                        'enabled' => true,
                    ],
                ],
                'cache'                   => [
                    'enabled'             => true,
                    'file'                => '/tmp/routes.php',
                    'mode'                => 'compiled',
                    'backend'             => 'x',
                    'strict'              => true,
                    'write_fail_strategy' => 'throw',
                ],
            ],
        ]);

        self::assertTrue($config->cacheEnabled);
    }

    public function testParsesResolvedClassicRoutesMiddlewareDisplayMode(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'    => [],
                'route_list' => [
                    'classic_routes_middleware_display' => 'resolved',
                ],
            ],
        ]);

        self::assertSame('resolved', $config->classicRoutesMiddlewareDisplay);
    }

    public function testParsesMezzioRoutesListCommandOverride(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'override_mezzio_routes_list_command' => true,
            ],
        ]);

        self::assertTrue($config->overrideMezzioRoutesListCommand);
    }

    public function testThrowsWhenMezzioRoutesListCommandOverrideIsInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'override_mezzio_routes_list_command' => 'true',
            ],
        ]);
    }

    public function testThrowsWhenRouteListTypeIsInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'    => [],
                'route_list' => 'invalid',
            ],
        ]);
    }

    public function testThrowsWhenClassicRoutesMiddlewareDisplayModeIsInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'    => [],
                'route_list' => [
                    'classic_routes_middleware_display' => 'invalid',
                ],
            ],
        ]);
    }

    public function testParsesPsr4DiscoveryConfiguration(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'   => [],
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['/app/src'],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => [
                            'App\\' => '/app/src',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($config->discoveryEnabled);
        self::assertSame('psr4', $config->discoveryStrategy);
        self::assertSame([
            'App\\' => '/app/src',
        ], $config->discoveryPsr4Mappings);
    }

    public function testThrowsWhenDiscoveryStrategyInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'   => [],
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['/app/src'],
                    'strategy' => 'invalid',
                ],
            ],
        ]);
    }

    public function testThrowsWhenPsr4StrategyHasNoMappings(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'   => [],
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['/app/src'],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => [],
                    ],
                ],
            ],
        ]);
    }

    /** @param array<mixed> $mappings */
    #[DataProvider('invalidPsr4Mappings')]
    public function testInvalidPsr4MappingThrows(array $mappings): void
    {
        $this->expectException(InvalidConfigurationException::class);
        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes'   => [],
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['/app/src'],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => $mappings,
                    ],
                ],
            ],
        ]);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function invalidPsr4Mappings(): iterable
    {
        yield 'empty namespace' => [[
            '' => 'src',
        ]];

        yield 'empty path' => [[
            'Ns' => '',
        ]];

        yield 'integer namespace key' => [[
            0 => 'src',
        ]];

        yield 'non-string path' => [[
            'Ns' => 5,
        ]];

        yield 'namespace of separators only' => [[
            '\\' => 'src',
        ]];

        yield 'path of separators only' => [[
            'Ns' => '/',
        ]];
    }

    public function testShippedConfigTemplateIsValid(): void
    {
        $root = require __DIR__ . '/../../config/autoload/routing-attributes.global.php';

        $config = RoutingAttributesConfig::fromRootConfig($root);

        self::assertFalse($config->discoveryEnabled);
    }

    #[DataProvider('oldOrientationMappings')]
    public function testOldMappingOrientationThrowsWithHint(string $key, string $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"' . $key . '"');
        $this->expectExceptionMessage('namespace => path');
        $this->expectExceptionMessage('swap');
        RoutingAttributesConfig::fromRootConfig($this->psr4Config([
            $key => $value,
        ]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function oldOrientationMappings(): iterable
    {
        yield 'relative path key' => ['src/Foo', 'App\Foo'];

        yield 'absolute path key' => ['/abs/src', 'App'];

        yield 'dot path key' => ['./src', 'App'];
    }

    public function testValidMappingsPass(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig($this->psr4Config([
            'App\\' => 'src/',
            'Lib'   => 'src/lib',
        ]));

        self::assertSame([
            'App\\' => 'src/',
            'Lib'   => 'src/lib',
        ], $config->discoveryPsr4Mappings);
    }

    public function testTwoNamespacesOnSamePathThrow(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"App\"');
        $this->expectExceptionMessage('"Other"');
        $this->expectExceptionMessage('"src"');
        RoutingAttributesConfig::fromRootConfig($this->psr4Config([
            'App\\' => 'src/',
            'Other' => 'src',
        ]));
    }

    #[DataProvider('mappingsOutsideDiscoveryPaths')]
    public function testMappingPathOutsideDiscoveryPathsThrows(string $namespace, string $path): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"' . $path . '"');
        $this->expectExceptionMessage('routing_attributes.discovery.paths');
        RoutingAttributesConfig::fromRootConfig($this->psr4Config([
            $namespace => $path,
        ]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function mappingsOutsideDiscoveryPaths(): iterable
    {
        yield '1.x mapping whose key is a valid namespace' => ['src', 'App'];

        yield 'same directory written differently' => ['App', './src'];

        yield 'sibling sharing a name prefix' => ['App', 'src2'];
    }

    public function testMappingPathMayContainDiscoveryPath(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['src/Module/Rest/src/Handler/'],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => [
                            'Rest' => 'src/Module/Rest/src',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame([
            'Rest' => 'src/Module/Rest/src',
        ], $config->discoveryPsr4Mappings);
    }

    public function testTokenStrategyDoesNotCheckMappingPaths(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['src'],
                    'strategy' => 'token',
                    'psr4'     => [
                        'mappings' => [
                            'App' => 'lib',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame('token', $config->discoveryStrategy);
    }

    #[DataProvider('invalidlyTypedConfigurations')]
    public function testRejectsInvalidlyTypedConfigurationKeys(mixed $routingAttributes, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => $routingAttributes,
        ]);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidlyTypedConfigurations(): iterable
    {
        yield 'routing_attributes' => ['invalid', '"routing_attributes" must be an array; received string.'];

        yield 'classes' => [[
            'classes' => 'App\Handler',
        ], '"routing_attributes.classes" must be an array; received string.'];

        yield 'class entry' => [[
            'classes' => ['App\Handler', 42],
        ], 'must contain non-empty strings; received int at index "1".'];

        yield 'empty class entry' => [[
            'classes' => [''],
        ], 'must contain non-empty strings; received string at index "0".'];

        yield 'discovery enabled' => [
            [
                'discovery' => [
                    'enabled' => 'yes',
                ],
            ],
            '"routing_attributes.discovery.enabled" must be a boolean; received string.',
        ];

        yield 'discovery paths' => [
            [
                'discovery' => [
                    'enabled' => true,
                    'paths'   => '/app/src',
                ],
            ],
            '"routing_attributes.discovery.paths" must be an array; received string.',
        ];

        yield 'discovery psr4' => [
            [
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => [__DIR__],
                    'strategy' => 'psr4',
                    'psr4'     => 'App\\',
                ],
            ],
            '"routing_attributes.discovery.psr4" must be an array; received string.',
        ];

        yield 'discovery psr4 mappings' => [
            [
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => [__DIR__],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => 'App\\',
                    ],
                ],
            ],
            '"routing_attributes.discovery.psr4.mappings" must be an array; received string.',
        ];
    }

    public function testModifierPrioritiesDefaultToEmpty(): void
    {
        self::assertSame([], RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [],
        ])->modifierPriorities);
        self::assertSame([], RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => null,
            ],
        ])->modifierPriorities);
    }

    public function testParsesModifierPriorities(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => [
                    'App\A'  => 10,
                    '\App\B' => -5,
                ],
            ],
        ]);

        self::assertSame([
            'App\A' => 10,
            'App\B' => -5,
        ], $config->modifierPriorities);
    }

    public function testThrowsWhenModifierPrioritiesIsNotArray(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('routing_attributes.modifier_priorities');

        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => 'x',
            ],
        ]);
    }

    /**
     * @param array<array-key, mixed> $priorities
     */
    #[DataProvider('invalidModifierPriorityKeys')]
    public function testThrowsForInvalidModifierPriorityKey(array $priorities): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('routing_attributes.modifier_priorities');

        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => $priorities,
            ],
        ]);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidModifierPriorityKeys(): iterable
    {
        yield 'integer key' => [[
            0 => 1,
        ]];

        yield 'empty key' => [[
            '' => 1,
        ]];

        yield 'backslash only' => [[
            '\\' => 1,
        ]];

        yield 'duplicate after stripping' => [[
            'App\A'  => 1,
            '\App\A' => 2,
        ]];
    }

    #[DataProvider('invalidModifierPriorityValues')]
    public function testThrowsForInvalidModifierPriorityValue(mixed $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('App\A');

        RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => [
                    'App\A' => $value,
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidModifierPriorityValues(): iterable
    {
        yield 'bool' => [true];

        yield 'float' => [1.5];

        yield 'numeric string' => ['10'];

        yield 'null' => [null];
    }

    public function testCacheFingerprintChangesWithModifierPriorities(): void
    {
        $fingerprint = static fn (array $priorities): string => RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => $priorities,
            ],
        ])->cacheFingerprint();

        self::assertNotSame($fingerprint([]), $fingerprint([
            'App\A' => 1,
        ]));
        self::assertNotSame($fingerprint([
            'App\A' => 1,
        ]), $fingerprint([
            'App\A' => 2,
        ]));
    }

    public function testCacheFingerprintIgnoresModifierPriorityOrder(): void
    {
        $fingerprint = static fn (array $priorities): string => RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'modifier_priorities' => $priorities,
            ],
        ])->cacheFingerprint();

        self::assertSame(
            $fingerprint([
                'App\A' => 1,
                'App\B' => 2,
            ]),
            $fingerprint([
                'App\B' => 2,
                'App\A' => 1,
            ]),
        );
    }

    public function testCacheFingerprintOmitsEmptyModifierPriorities(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'classes' => ['App\Handler\PingHandler'],
            ],
        ]);

        self::assertSame(hash('sha256', serialize([
            'classes'                          => ['App\Handler\PingHandler'],
            'duplicate_strategy'               => 'throw',
            'discovery_enabled'                => false,
            'discovery_paths'                  => [],
            'discovery_strategy'               => 'token',
            'discovery_psr4_mappings'          => [],
            'cache_release'                    => null,
            'package_version'                  => 'v',
        ])), $config->cacheFingerprintFor('v'));
    }

    public function testCacheFingerprintDependsOnPackageVersion(): void
    {
        $config = self::cacheConfig([]);

        self::assertNotSame($config->cacheFingerprintFor('a'), $config->cacheFingerprintFor('b'));
    }

    public function testCacheFingerprintUsesInstalledPackageVersion(): void
    {
        $package = 'sirix/mezzio-routing-attributes';
        $config  = self::cacheConfig([]);
        // The dev-lowest CI job autoloads sources via PSR-4, so the package itself may not be registered.
        $version = InstalledVersions::isInstalled($package)
            ? InstalledVersions::getReference($package) ?? InstalledVersions::getPrettyVersion($package)
            : null;

        self::assertSame($config->cacheFingerprintFor($version), $config->cacheFingerprint());
    }

    public function testCacheWriteOnMissDefaultsToTrue(): void
    {
        self::assertTrue($this->cacheConfig([])->cacheWriteOnMiss);
    }

    public function testCacheWriteOnMissCanBeDisabled(): void
    {
        self::assertFalse($this->cacheConfig([
            'write_on_miss' => false,
        ])->cacheWriteOnMiss);
    }

    public function testCacheWriteOnMissMustBeBoolean(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('routing_attributes.cache.write_on_miss');

        $this->cacheConfig([
            'write_on_miss' => 'no',
        ]);
    }

    public function testCacheWriteOnMissIgnoredWhenCacheDisabled(): void
    {
        $config = RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'cache' => [
                    'enabled'       => false,
                    'write_on_miss' => 'no',
                ],
            ],
        ]);

        self::assertTrue($config->cacheWriteOnMiss);
    }

    public function testCacheWriteOnMissDoesNotChangeFingerprint(): void
    {
        self::assertSame(
            $this->cacheConfig([
                'write_on_miss' => true,
            ])->cacheFingerprint(),
            $this->cacheConfig([
                'write_on_miss' => false,
            ])->cacheFingerprint()
        );
    }

    /**
     * @param array<string, string> $mappings
     *
     * @return array<string, mixed>
     */
    private function psr4Config(array $mappings): array
    {
        return [
            'routing_attributes' => [
                'classes'   => [],
                'discovery' => [
                    'enabled'  => true,
                    'paths'    => ['src'],
                    'strategy' => 'psr4',
                    'psr4'     => [
                        'mappings' => $mappings,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $extraCacheConfig
     */
    private function cacheConfig(array $extraCacheConfig): RoutingAttributesConfig
    {
        return RoutingAttributesConfig::fromRootConfig([
            'routing_attributes' => [
                'cache' => [
                    'enabled' => true,
                    'file'    => '/cache/routes.php',
                    ...$extraCacheConfig,
                ],
            ],
        ]);
    }
}
