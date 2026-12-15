# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html) for the documented `2.x` public API.

## [2.0.0] - 2026-12-15

### Removed

- **Method routes, callable handlers, and class prefixes.** Route attributes are now `TARGET_CLASS` only. A route attribute on any method (including an inherited one, or `handle()`/`process()` itself) fails route extraction with `InvalidRouteDefinitionException`. Plain (non-PSR-15) classes are no longer supported and are skipped by discovery. Migrate by moving the route attribute to the class and making the routed method `handle()` of a PSR-15 handler; modifier attributes on `handle()`/`process()` keep working. A 1.x method route declared on a parent or abstract class was inherited by children; in 2.0 put the attribute on each concrete PSR-15 class, since PHP does not inherit class attributes.
- `routing_attributes.handlers` (and `HANDLERS_MODE_*`) and `routing_attributes.discovery.psr4.fallback_to_token`. Both now throw `InvalidConfigurationException` when present, whatever the value, so delete them from the configuration.
- The 0.x removed-option checks (`lazy_service_resolution`, `discovery.class_map_cache`, `cache.mode`, `cache.backend`, `cache.strict`, `cache.write_fail_strategy`): these keys are now ignored.
- `AttributeRouteProvider::DUPLICATE_STRATEGY_*` and the deprecated constant of `RouteMiddlewareDisplayResolver`.
- The four deprecated config parsers (`HandlersConfigParser`, `DuplicateStrategyConfigParser`, `RouteListConfigParser`, `OverrideMezzioRoutesListCommandConfigParser`).
- The legacy modifier bridge (the `collectClassModifiers()` tuple and `ModifierCollectionRegistry`), `MethodInvokerMiddleware`, and `MethodSignatureValidator`.
- The automatic `mezzio:routes:list` alias registered when `mezzio/mezzio-tooling` is absent; use `routing-attributes:routes:list`.
- The README section "Upgrading from 0.1.x".

### Changed

- `discovery.psr4.mappings` is read as `namespace => path`, as in Composer `autoload.psr-4` (the previous orientation was reversed); a trailing `\` on the namespace and a trailing `/` on the path are accepted. Files under `discovery.paths` that no mapping covers are skipped instead of falling back to token scanning. Write `discovery.paths` and mapping paths in the same form (`./src` and `src` never match); relative paths are relative to the working directory. With `strategy=psr4`, an invalid mapping entry throws `InvalidConfigurationException`: a key that is not a valid namespace, two namespaces mapped to the same path, or a mapping path that is neither inside nor around any `discovery.paths` entry (this catches a 1.x `path => namespace` entry such as `'src' => 'App'`, and `./src` written against `src`). Swap key and value in every 1.x mapping.
- `ServiceMiddlewareResolver` is no longer a container service.
- Discovery keeps non-abstract PSR-15 classes only.
- `routing-attributes:routes:list` loads `config/routes.php` relative to the working directory when no mezzio-tooling config loader exists (documented).
- Dependency floors: `mezzio/mezzio-router` `^4.1`, `psr/http-message` `^2.0`, `psr/container` `^2.0`, `sirix/mezzio-routing-contracts` `^1.3`; dev `sirix/mezzio-radixrouter` `^4.1`. The PHP window is unchanged.
- All classes outside the public API are marked `@internal`; the README "Stability and Public API" lists the 2.x public API.
- With `strategy=psr4`, a file is kept only when it declares the class its path maps to, so discovery no longer includes non-class files such as `bootstrap.php` or `functions.php` under a mapping.
- A route modifier attribute on a method other than the route class handler method (`handle()`, or `process()` for middleware) (inherited and trait methods included) fails extraction with `InvalidRouteDefinitionException` instead of being ignored. This includes `process()` of a class that implements both PSR-15 interfaces, where `handle()` serves the route.
- Upgrading from 1.x invalidates compiled cache artifacts once, because the fingerprint includes the package version: run `routing-attributes:cache:warmup` after upgrading.

### Added

- Public route table: `RouteDefinitionResolver` is registered in the container and `resolve()` returns the extracted `list<RouteDefinition>` (configured plus discovered classes, after the duplicate strategy) without touching the compiled cache. `RouteDefinition` is public API through its readonly properties; the constructors of both classes are internal.

### Fixed

- `discovery.psr4.mappings` written Composer-style (`namespace => path`) silently fell back to token scanning instead of resolving classes through the mappings.
- Discovery no longer misreads a named argument called `namespace` (for example `#[Marker(namespace: 'x')]`) as a namespace declaration, which dropped the class and gave later classes in the file the wrong namespace.

## [1.6.0] - 2026-12-12

### Added

- Routes dropped by `duplicate_strategy=ignore` are logged as a PSR-3 `warning` (`Ignored duplicate attribute route.`) with the reason, path, methods, name, dropped handler, and kept handler, when a logger service is available. Filtering is unchanged, and a logger that throws never breaks route registration.
- `routing_attributes.cache.write_on_miss` (`bool`, default `true`). With `false`, a cache miss at runtime extracts routes in memory without writing the artifact, creating directories, or logging write errors; `routing-attributes:cache:warmup` still writes. The README now recommends this strict setup for production instead of requiring a read-only cache directory.
- Optional `routing_attributes.modifier_priorities` configuration (modifier class => integer, higher runs earlier) orders middleware contributed by route attribute modifiers on each route. Unconfigured modifiers have priority `0` and equal priorities keep declaration order, so applications without this key behave as before. Middleware declared in route attributes and route defaults are not affected. The setting is part of the compiled cache fingerprint.

### Fixed

- A rewritten compiled route cache artifact is now invalidated in opcache, so it is picked up even with `opcache.validate_timestamps=0` instead of serving the replaced artifact until opcache is reset. The invalidation applies only to the opcache of the process that writes the artifact: a `routing-attributes:cache:warmup` run from the CLI does not invalidate PHP-FPM's opcache, so when warmup rewrites a path that PHP-FPM has already cached, reload PHP-FPM or invalidate the path in it (or warm into a new, release-specific path). When the opcache API is restricted (`opcache.restrict_api`), the invalidation warning is logged and the save still succeeds, even under an error handler that converts warnings to exceptions.
- A compiled route cache artifact that throws (other than a Mezzio router exception) while registering routes before it has added any route is now treated as a cache miss (routes are extracted and the artifact is rewritten per `cache.write_on_miss`) and logged as a warning (a logger that throws is ignored), instead of failing boot. A failure after routes were added still fails boot, since registering again would duplicate them. After the rewritten artifact is saved, the same provider instance registers from the new artifact instead of the remembered broken one.
- Route defaults written under the same key by two different modifier classes on one route no longer silently keep the last value: route extraction (including `routing-attributes:cache:warmup`) now fails with `InvalidRouteDefinitionException`. The same modifier class may still override its own keys (method over class, later over earlier). Applications that relied on the previous last-wins behavior across different modifiers must give one of the options a distinct key.
- Modifier attributes on the handler method of a class-level route (`handle()` for a request handler, otherwise `process()`) were silently ignored, so, for example, an access-control modifier on `handle()` did not protect a route declared on the class. They are now merged after the class modifiers with the same rules as for method-level routes; a method that overrides an inherited handler must repeat the attributes. **After upgrading, a previously ignored attribute may enable an access check or stop route extraction on a conflict**: review such classes and rebuild the route cache.
- A listed class without route attributes no longer fails route extraction because of its modifier attributes (for example, two different modifiers claiming one default key); such a class registers no routes, as before.

### Changed

- The compiled cache fingerprint includes the installed version (Composer reference) of this package, so artifacts generated by another package version are treated as a cache miss instead of calling changed internal APIs. Upgrading invalidates existing artifacts once; warm the cache again during deploy. Requires `composer-runtime-api` ^2.0.
- Removed redundant reflection type checks in method signature validation flagged by PHPStan 2.4 (intersection type members are always named types); behavior is unchanged.
- A test fixture method is no longer empty, so newer Rector releases keep the non-public method that the test exercises.
- `RoutingAttributesConfig::DUPLICATE_STRATEGY_*` now reference `DuplicateRouteResolver::STRATEGY_*`, the single source of the `throw`/`ignore` values; the values are unchanged.
- README: attribute routes are registered before the routes in `config/routes.php`.
- Development: tests run on PHP 8.3 again and pass when the package is not registered in Composer (lowest-dependency job); `composer analyse-deps` treats the optional `ext-zend-opcache` as allowed.

### Deprecated

Planned for removal in 2.0:

- `AttributeRouteProvider::DUPLICATE_STRATEGY_THROW` and `DUPLICATE_STRATEGY_IGNORE`; use `DuplicateRouteResolver::STRATEGY_*`.
- The `ModifierCollectionRegistry` constructor argument of `RouteDefinitionBuilder` and passing the `collectClassModifiers()` array tuple to `buildForMethodWithAttributes()`; pass the `ModifierCollection` from `collectClassModifierCollection()`.

## [1.5.0] - 2026-11-21

### Changed

- Supported PHP window is now 8.3–8.6 (8.6 added, 8.2 dropped).
- On PHP 8.6, `mezzio/mezzio-router` 4.3+ is required: 3.x and 4.0–4.2 do not allow PHP 8.6. The CI matrix skips PHP 8.6 with `mezzio-router` `^3.15`; on PHP 8.6 Composer installs `sirix/mezzio-routing-contracts` 1.3.0, the first release that allows it.
- Class constants are now typed (Rector `UP_TO_PHP_83`); all affected classes are `final`, so values and usage are unchanged.
- Development tooling: PHPUnit `^12.5`, `sirix/mezzio-radixrouter` `^3.2.3 || ^4.1`, Rector `UP_TO_PHP_83` (without the obsolete `EARLY_RETURN` set), PHP CS Fixer `@PHP8x3Migration`; CI covers PHP 8.3–8.6, the lowest-dependency and Windows jobs run on PHP 8.3.

### Added

- Tests for previously untested failure paths: blank route paths, names, methods and middleware lists; blank and numeric unique-middleware keys; invalidly typed configuration keys; corrupt compiled route-cache files (treated as a cache miss); nullable and scalar handler return types; comments around the `class` keyword during token discovery; non-PHP files in PSR-4 discovery.

## [1.4.3] - 2026-09-14

### Fixed

- Route discovery filter now reuses a single `ReflectionClass` instance per candidate class instead of re-instantiating reflection, and checks PSR-15 interfaces through reflection.
- The compiled route-cache container factory now honors `cacheEnabled=false` even when an application injects an inconsistent configuration object with a non-null cache file.
- Route defaults can no longer override the reserved package-owned route option `sirix_routing_attributes.middleware_display`; all other default precedence is unchanged.

### Changed

- Route definition extraction normalizes class-level route middleware once per builder call instead of once per repeatable route attribute; extraction results and ordering are unchanged.

## [1.4.2] - 2026-09-11

### Fixed

- Use the collision-free `MiddlewareSpecification::signature()` from `sirix/mezzio-routing-contracts ^1.2.1` as the canonical identity for aggregating middleware and compiled middleware signatures.
- Keep the normal attribute extractor stateless; the deprecated `collectClassModifiers()` two-element tuple is now the only compatibility bridge that retains hidden unique-middleware keys on the same builder instance. A value-equivalent reconstructed specification restores those keys through its canonical signature; a divergent tuple does not and therefore loses its hidden unique keys.
- Generate compiled route-cache defaults with `serialize_precision=-1` and restore the previous PHP setting, including when generation fails.
- Reject a service-id string and a `MiddlewareSpecification` under the same aggregating middleware key as conflicting identities.

### Added

- Pin all GitHub Actions to full commit SHAs and disable persisted checkout credentials.

## [1.4.1] - 2026-09-10

### Fixed

- Isolated the route-provider benchmark discovery corpus from negative extractor fixtures. Both discovery strategies retain their four-route workload and now verify that invariant during the benchmark run.

## [1.4.0] - 2026-09-10

### Added

- Opt-in support for `AggregatingRouteAttributeModifierInterface`, allowing modifiers to merge accumulated defaults and declare keyed middleware that occurs once per route pipeline.

### Fixed

- Repeatable aggregating modifiers no longer overwrite earlier defaults or execute duplicate keyed middleware. Conflicting middleware for the same key now fails route extraction instead of silently selecting one.
- Preserved shallow default merging and repeatable middleware entries for existing non-aggregating modifiers.

### Documentation

- Documented the `sirix/mezzio-routing-contracts ^1.2` requirement for aggregating modifiers and the compatible mapper integration requirements.

## [1.3.3] - 2026-09-08

### Documentation

- Updated route defaults and optional-placeholder examples for `sirix/mezzio-radixrouter` 3.2.3+. Defaults are now merged into matched route parameters, so missing optional parameters become request attributes; path-captured values still take precedence.

### Tests

- Updated integration test expectations for optional placeholder defaults to match `sirix/mezzio-radixrouter` 3.2.3+ behavior.

## [1.3.2] - 2026-09-07

### Changed

- Simplified compiled route-cache and route-registration internals by sharing captured filesystem-error handling and removing redundant signature forwarding.
- Decoupled route registration from the CLI middleware-display resolver while preserving compatibility aliases for the previous route option constant and configuration parsers; the legacy parsers are now deprecated in favor of `RoutingAttributesConfig::fromRootConfig()`.

### Tests

- Added isolated compatibility checks for the lowest supported runtime and development dependencies, optional CLI/tooling integrations, and runtime behavior without optional providers.

### Documentation

- Corrected custom modifier imports and callable handler examples, including container registration requirements and complete response examples.
- Documented sequential class prefixes, middleware/default precedence, inherited methods, and abstract-class discovery.
- Clarified adapter-specific defaults and optional placeholders using HTTP-tested Radix behavior, lazy pipeline lifetime, and warmup limitations.
- Added route-list JSON, sorting, filter, alias, and override examples. ANY routes retain an empty `methods` string for compatibility with existing JSON consumers; public runtime behavior is unchanged.

## [1.3.1] - 2026-09-06

### Fixed

- Class-level routes select the PSR-15 entry point by interface, retaining request-handler priority when both interfaces are implemented.
- Automatic discovery excludes abstract classes while preserving explicit abstract service bindings and classes with private constructors.
- Route extraction rejects middleware specifications without a non-empty factory ID before cache warmup can replace an existing artifact; factory service IDs remain lazy and need not be class names.
- Duplicate resolution accounts for automatically generated Mezzio route names, including ANY routes and ordered, uppercased HTTP methods.
- Callable routes accept a trailing variadic parameter after the request and handler while retaining argument and response type validation.

## [1.3.0] - 2026-08-18

### Added

- Support for `MiddlewareSpecification` entries returned by `RouteAttributeModifierInterface::getMiddleware()`.
- `LazySpecMiddleware` for lazy, container-aware resolution of specification-based middleware.

### Changed

- `RouteDefinition::$middlewareServices` accepts `MiddlewareSpecification` values alongside service-id strings.
- `MiddlewarePipelineFactory` resolves specification entries through `MiddlewareFactoryInterface`; string entries keep their existing path.
- `RouteMiddlewareDisplay::format()` renders specification entries with an optional `[factory: ...]` suffix.

## [1.2.0] - 2026-08-13

### Added

- Shared `RoutingAttributesConfig` container service, giving runtime services and the route-list command delegator one validated configuration source.
- `RouteDefinitionResolver` internal service shared by application registration and cache warmup.
- Fresh-process cache benchmarks using real route attributes and `shared`, `mixed`, and `unique` route corpora.
- Benchmark smoke checks in CI, including 12,800-route `mixed` and `unique` corpora.

### Changed

- Compiled route-cache artifacts now use format `2` and a single prepared-row registrar format. Existing format-`1` artifacts are treated as cache misses and rebuilt.
- Cache artifacts precompute route names and middleware displays, deduplicate middleware signatures, and avoid per-route `RouteDefinition` allocation on cache hits.
- Discovery is deferred until an actual compiled-cache miss; a valid cache artifact bypasses discovery entirely.
- Cold and compiled registration share the same route-option/default semantics; cold registration remains streaming and does not stage all routes in temporary arrays.
- `RouteCacheLoader` keeps its loaded artifacts per loader instance rather than in function-static process state. Long-running workers must still reload or restart after a new artifact is deployed.
- Pipeline factory methods now use signature-oriented names: `createFromSignature()` and `createUncachedFromSignature()`.
- Route-list configuration, including `override_mezzio_routes_list_command`, is parsed by `RoutingAttributesConfig`.
- Route cache threshold benchmark transports large class inventories through a private manifest instead of process arguments.

### Fixed

- Invalid or malformed compiled cache artifacts now behave as cache misses and are rebuilt instead of failing route registration.
- Duplicate route detection now identifies overlapping HTTP method sets, including `ANY` routes, before Mezzio registration.
- Callable-mode discovery skips unrelated plain classes and discovers route-bearing callable classes correctly.
- Callable handlers now reject incompatible second parameters during validation instead of failing at invocation.
- Compiled cache rejects non-cache-compatible route defaults before generating an unusable PHP artifact.
- Route-list filters combine active criteria with AND semantics.
- Route cache write failures remain non-fatal at runtime but are observable through the optional PSR-3 logger and fail explicit cache warmup.
- Route-list fallback loading and middleware display handling were made more resilient.
- Threshold benchmarks no longer exceed OS argument-length limits for large `mixed` or `unique` corpora.

### Removed

- Competing inline/compact compiled artifact layouts and their automatic threshold selection.
- Cache-probe and loader helper methods superseded by the lazy cache-miss flow.
- Redundant route-config loader wrappers and unused discovery inventory metadata.

### Security

- Compiled cache loading continues to reject symlink and non-regular artifact targets and validates format and configuration fingerprint before registration.
- Production documentation now requires a deploy-owned, runtime-read-only cache directory; PHP artifacts are executable code and must never be stored in shared-writable locations.

### Documentation

- Reworked benchmark methodology and documented current fresh-process reference measurements.
- Documented cache warmup, release identifiers, cache-directory ownership, and required long-running worker reloads.
- Added UML sequence diagram of Mezzio routing registration/runtime flow in `docs/routing-with-mezzio.puml`.

## [1.1.0] - 2026-08-12

### Added

- Versioned compiled route-cache artifacts with a fingerprint of the effective route-producing configuration and optional `routing_attributes.cache.release` deployment identifier.
- `routing-attributes:cache:warmup` command for explicit cache generation during deployment.
- Optional PSR-3 logging of route-cache write failures when `Psr\Log\LoggerInterface` is installed and registered in the container; `psr/log` is now suggested for this integration.

### Changed

- Cache saves now report success or failure to callers, allowing cache warmup to return a non-zero exit code when it cannot produce an artifact.
- Cache artifacts are written through a same-directory temporary file and atomic rename on POSIX; Windows safely replaces an existing artifact before rename.
- Documentation now describes deploy-time cache warmup, release identifiers, runtime/deploy filesystem responsibilities, and optional `sirix/monolog` logging integration.

### Fixed

- Cache loading rejects symlink and non-regular artifact targets before evaluating PHP.
- Cache warmup fails without writing an artifact when any configured discovery directory is missing.
- Cache fingerprints are binary-safe for valid configured paths containing non-UTF-8 bytes.
- Temporary cache files are removed when atomic replacement fails.

### Removed

- Unused `RouteCacheStorage::load()` and `RouteCacheStorage::exists()` methods, which bypassed hardened artifact loading.

### Tests

- Added regression coverage for cache format/fingerprint mismatches, release changes, unsafe cache targets, cache write failures and logger wiring.
- Added warmup coverage for missing discovery paths and non-zero write-failure exits.

## [1.0.3] - 2026-08-11

### Fixed

- Fixed compiled route-cache generation for defaults containing indexed nested arrays.

## [1.0.2] - 2026-08-11

### Changed

- Compiled-route cache defaults are now validated before cache generation and must be recursively scalar values, `null`, or arrays; unsupported values and recursive arrays are rejected with a configuration error instead of generating an unusable cache artifact.
- Callable handler methods now validate the type of the downstream handler argument while continuing to allow trailing optional parameters that receive their declared default values.
- Callable-mode discovery now includes plain classes only when they declare a method-level route attribute; unrelated classes are skipped.
- Route-list filters now combine active name, path, middleware, and method criteria with AND semantics.

### Fixed

- Malformed compiled route-cache artifacts are treated as cache misses and rebuilt instead of failing application boot.
- Duplicate-route detection now recognises overlapping HTTP method sets, including `ANY` routes, before registration reaches Mezzio.

### Tests

- Added regression coverage for malformed cache rebuilds, cache-compatible defaults, callable handler signatures, callable-mode discovery, overlapping duplicate routes, and combined route-list filters.

## [1.0.1] - 2026-05-27

### Fixed

- Fixed route-list filtering for route names, paths, and middleware strings containing regex-special characters by treating filter input as a literal search prefix/pattern

### Changed

- Reduced duplicated test fixture code in compiled route cache and route-list command coverage by introducing reusable test helpers

### Tests

- Added regression coverage for duplicate route detection by path and methods, including method order, case normalization, and `ANY` routes
- Added negative coverage for route cache loader payload validation and service middleware resolver error branches
- Added regression coverage for route-list filters using literal route names and paths with special characters

## [1.0.0] - 2026-05-26

### Added

- Added stable public API documentation covering supported route attributes, configuration keys, the package `ConfigProvider`, optional CLI command names, and the custom attribute modifier contract
- Added upgrade notes for applications moving from `0.1.x` to `1.0.0`
- Added GitHub Actions checks for Composer normalization and dependency analysis
- Added targeted release-hardening coverage for route cache loading/storage, cache/discovery factories, PHP class-name parsing, and route-list command output

### Changed

- Prepared first stable `1.0.0` release documentation without adding new feature scope
- Updated `sirix/mezzio-routing-contracts` requirement to stable `^1.0`
- Documented internal package infrastructure interfaces with `@internal`
- Refreshed benchmark baseline and README benchmark numbers on PHP `8.2.30`, with the fixture corpus and route counts documented

## [0.1.10] - 2026-05-25

### Added

- Added direct production requirements for `ext-tokenizer`, `psr/http-message`, and `psr/http-server-handler` to match symbols used by source code
- Added `composer-dependency-analyser.php` configuration for guarded optional CLI and Mezzio Tooling integrations
- Added `composer coverage` command backed by PCOV
- Added a GitHub Actions coverage job that installs PCOV, prints coverage in the workflow log, and uploads `coverage.txt`
- Added Composer `suggest` entries for optional CLI/tooling packages
- Added regression coverage for compiled route cache generation:
  - blank route names are restored as `null`
  - duplicate compiled middleware signatures reuse the same middleware instance
  - inline cache artifact generation is used at the inline route limit
  - chunked cache artifact generation is used above the inline route limit
- Added regression coverage ensuring class-level modifier attributes are instantiated once per class when multiple method-level routes are extracted

### Changed

- Class-level route modifier attributes are now collected once per class for method-level route extraction, reducing repeated reflection and attribute instantiation
- `RouteCacheStorage::save()` now has an explicit best-effort `void` contract instead of returning a success flag that callers did not consume
- README now documents optional CLI dependencies, PCOV coverage usage, and best-effort compiled cache writes
- Dependency analysis now treats `laminas/laminas-cli`, `symfony/console`, and Mezzio Tooling classes as optional integrations instead of required runtime dependencies

### Fixed

- Fixed dependency analysis failures caused by undeclared direct runtime dependencies
- Fixed misleading route cache storage return semantics when a temporary cache file could not be renamed into place

## [0.1.9] - 2026-05-09

### Changed

- Extracted `RouteAttributeModifierInterface` into a separate package `sirix/mezzio-routing-contracts`
- Updated namespace from `Sirix\Mezzio\Routing\Attributes\Contract\RouteAttributeModifierInterface` to `Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface`

### Removed

- Removed local `RouteAttributeModifierInterface` in favor of the contracts package

## [0.1.8] - 2026-05-08

### Added

- New `RouteAttributeModifierInterface` for creating custom attributes that can inject middleware and route defaults
- Support for route `defaults` in `RouteDefinition`, allowing attributes to provide default values for route parameters
- Support for class-level and method-level attribute modifiers in `RouteDefinitionBuilder`
- Documentation for Custom Attribute Modifiers in `README.md`

### Changed

- `RouteCacheGenerator` now persists and restores route `defaults` in the compiled cache artifact
- `AttributeRouteProvider` now applies route `defaults` to the registered Mezzio routes
- `RouteDefinition` constructor now accepts an optional `defaults` array

## [0.1.7] - 2026-05-07

### Added

- Added container-registered factories for core runtime services: `RouteRegistrarCacheInterface`, `DuplicateRouteResolver`, `MiddlewarePipelineFactory`, and `RouteMiddlewareDisplayResolver`
- Added integration coverage that verifies package dependencies can be configured through the real Laminas `ServiceManager`
- Added `@internal` marker to `NullDiscoveredClassesResolver`
- Added detailed benchmark documentation in `benchmarks/README.md`

### Changed

- Refactored package factories to resolve their dependencies from the container, making `AttributeRouteProviderFactory` and CLI factories more self-contained
- `AttributeRouteProviderFactory` now skips discovery by returning an empty discovered-class list when a compiled cache artifact is already usable
- `AttributeRouteExtractorFactory` now reuses a single `RouteAttributeReader` instance for the extractor and route definition builder
- Updated README production guidance for explicit class lists, compiled cache warmup, discovery usage, worker reloads, and current benchmark results
- Reworked benchmark scripts to use the same factory-built services as the package runtime wiring, and refreshed `benchmarks/baseline.json`

### Fixed

- Fixed Laminas ServiceManager wiring by registering `ServiceMiddlewareResolver` through the supported `invokables` key instead of `invokable_factories`
- Fixed benchmark cache scenarios that previously enabled cache in configuration while injecting `NullRouteRegistrarCache`, causing cache-hit measurements to be invalid
- Fixed discovery benchmark scenarios that previously injected `NullDiscoveredClassesResolver`, causing discovery cache-hit runs to register zero routes
- Fixed benchmark `container_get_calls` reporting so it now reflects only lookups made during the timed `registerRoutes()` block

## [0.1.6] - 2026-05-06

### Added

- New specialized configuration parsers in `Sirix\Mezzio\Routing\Attributes\Config` namespace for modular and strict configuration handling
- New `RouteCacheGenerator`, `RouteCacheStorage`, and `RouteCacheLoader` services to separate cache generation, filesystem operations, and loading logic
- New `MethodSignatureValidator` for stricter extraction-time validation of route handler methods
- New `RouteDataNormalizer` to unify path, method, and middleware normalization logic
- New `DiscoveredClassesResolverInterface` for flexible class discovery strategies

### Changed

- Major refactoring of `CompiledRouteRegistrarCache` to delegate responsibilities to specialized services
- `AttributeRouteProvider` now uses explicit constructor injection instead of lazy-initialization/container-awareness
- `DiscoveryClassMapResolver` refactored to use explicit dependencies and implement the new resolver interface
- Improved `RoutingAttributesConfig` by delegating parsing to dedicated sub-parsers
- Streamlined `AttributeRouteExtractor` and `RouteDefinitionBuilder` by extracting validation and normalization logic
- Updated benchmark tooling with improved baseline comparisons

## [0.1.5] - 2026-03-16

### Fixed

- Fixed a bug in `ServiceMiddlewareResolver` where regular classes (not implementing `MiddlewareInterface`) could not use a method named `process`.
- Fixed a limitation in `MethodInvokerMiddleware` that prevented passing the request handler (`$handler`) to the called service method, which caused `ArgumentCountError`.

## [0.1.4] - 2026-03-14

### Added

- New CLI command `routing-attributes:cache:clear` for explicit compiled route cache invalidation/cleanup (with optional `--file` override)

### Changed

- Cache subsystem was simplified to a single compiled route artifact path (`routing_attributes.cache`) focused on warm-cache performance
- Startup flow now skips discovery when compiled cache artifact is present and valid, avoiding repeated class scan on cache-hit requests
- Discovery configuration was reduced to essential options only (`enabled`, `paths`, `strategy`, `psr4.mappings`, `psr4.fallback_to_token`)
- Default package config (`config/autoload/routing-attributes.global.php`) now enables compiled cache by default for production-oriented profile
- Compiled cache loading semantics are now explicit for long-running workers: artifact payload is treated as process-lifetime immutable
- Benchmark tooling was updated for cleaner cache-hit comparisons and threshold reporting (including non-peak usage delta)
- README was rewritten to reflect the simplified performance-first configuration model and current benchmark results

### Removed

- Removed legacy route definition cache implementation in favor of compiled cache artifact only
- Removed discovery class-map cache layer and its invalidation/validation mechanics
- Removed unsupported/legacy config keys:
  - `routing_attributes.lazy_service_resolution`
  - `routing_attributes.cache.mode`
  - `routing_attributes.cache.backend`
  - `routing_attributes.cache.strict`
  - `routing_attributes.cache.write_fail_strategy`
  - `routing_attributes.discovery.class_map_cache`

## [0.1.3] - 2026-03-14

### Changed

- Route definition cache payload format was optimized for lower memory overhead on cache-hit paths; cache format version was bumped, so old route cache files are now treated as cache misses and rebuilt
- Discovery class map cache load/validation path was simplified to reduce duplicate in-memory structures and unnecessary validation passes; cache format version was bumped, so old discovery cache files are now treated as cache misses and rebuilt
- Discovery file inventory representation and resolver internals were optimized to reduce cold-path allocation churn (including dedup/fingerprint construction improvements)
- Route registration path was streamlined to avoid avoidable temporary allocations when building middleware display/options and pipelines
- Benchmark output was hardened for repeatable comparisons: scenario ordering is now stable and scenario intent notes are included in report output
- Package defaults now keep caches disabled unless explicitly enabled by user configuration:
  - `routing_attributes.cache.enabled = false` (unchanged)
  - `routing_attributes.discovery.class_map_cache.enabled = false` (changed from `true`)
- README performance guidance now explicitly states that cache paths are not free and should be enabled only after measuring real benefit in the target project/environment

## [0.1.2] - 2026-03-13

### Changed

- CI now runs the QA matrix across all supported PHP versions (`8.2`, `8.3`, `8.4`, `8.5`) for both supported `mezzio/mezzio-router` branches (`^3.15` and `^4.1`)
- GitHub Actions workflow is now prepared for the Node.js 24 transition by forcing JavaScript actions onto Node 24 and updating official actions where newer major versions are available
- CLI route listing now defaults to upstream `mezzio:routes:list` behavior for classic routes defined outside attributes, and can optionally unwrap classic lazy-loaded routes to their resolved service name via `routing_attributes.route_list.classic_routes_middleware_display=resolved`
- CLI middleware filtering now matches the displayed middleware information more closely: attribute-defined routes are filterable by the rendered attribute pipeline, while classic routes continue to use the configured upstream/resolved classic-route display mode
- When `mezzio/mezzio-tooling` is not installed, CLI route listing now falls back to loading `config/routes.php` directly, so classic Mezzio routes still appear alongside attribute-defined routes

## [0.1.1] - 2026-03-12

### Changed

- CLI route listing now displays classic Mezzio routes more accurately when `mezzio:routes:list` is overridden by this package: lazy-loaded routes are shown by their underlying service name instead of `Mezzio\Middleware\LazyLoadingMiddleware`
- Optional console/tooling integration no longer requires direct compile-time references to `mezzio/mezzio-tooling` classes, allowing the package to be installed and analysed without that dependency
- CI now runs the full QA matrix across supported `mezzio/mezzio-router` versions again, including `^4.1`
- Documentation now explicitly covers hybrid routing setups where attribute-defined routes and classic routes from `config/routes.php` are used together in the same application
- Documentation now clarifies automatic `ConfigProvider` registration, support for both class-level and method-level route attributes, and that route parameter syntax depends on the configured Mezzio router implementation

## [0.1.0] - 2026-03-12

### Added

- Initial scaffold for `sirix/mezzio-routing-attributes`
- Route attributes and extractor skeleton
- Mezzio route provider integration primitives
- Method-level route attribute extraction for handler methods
- Support for route-specific middleware stacks that wrap a terminal handler method
- Class-level route prefixes inherited by method-level routes
- Class-level middleware inherited by method-level routes
- Attribute-aware CLI route listing via `routing-attributes:routes:list`
- Configurable override for `mezzio:routes:list` when `mezzio/mezzio-tooling` is installed
- Duplicate route detection for attribute-defined routes (by route name and by path+methods)
- Configurable duplicate handling strategy via `routing_attributes.duplicate_strategy` (`throw` or `ignore`)
- Package-specific runtime exceptions for invalid route middleware/handler services
- Optional require-based route cache via `routing_attributes.cache` (cache hit loads definitions from file; cache miss extracts and writes file)
- Cache metadata validation (`format_version`, duplicate strategy, classes fingerprint) with optional strict mode via `routing_attributes.cache.strict`
- Optional filesystem class discovery via `routing_attributes.discovery.paths` with require-based class map cache and optional `filemtime` validation
- Optional PSR-4 discovery strategy (`routing_attributes.discovery.strategy=psr4`) with configurable path-to-namespace mappings and token-parser fallback per file
- Configurable cache write failure strategies via `routing_attributes.cache.write_fail_strategy` and `routing_attributes.discovery.class_map_cache.write_fail_strategy` (`ignore|throw`)
- Configurable handler mode via `routing_attributes.handlers.mode` (`psr15|callable`) to allow method-level routes on plain controller/action classes
- Console command now supports non-tooling mode; when tooling is absent, `mezzio:routes:list` is registered as an alias to `routing-attributes:routes:list`
- CLI auto-registration is now tied to `laminas/laminas-cli`; plain Symfony Console setups require manual command registration
- Micro-benchmark script (`composer benchmark`) with warm/cold/discovery scenarios and JSON report output
- CI now runs benchmark reporting as a non-blocking step and uploads benchmark artifacts
- Extraction-time validation for method-level routes: target method visibility, request-argument signature compatibility, and declared return type compatibility
- Additional extractor test fixtures and negative tests for non-public methods, invalid signatures, and invalid declared return types
- Class-level route attributes now act as shared route metadata when method-level routes exist on the same class
- Documentation updated to reflect method-level handlers, middleware pipelines, class-level prefixes, and CLI integration
- Route cache hydration is now deterministic and fail-fast: any malformed route entry invalidates the whole payload (no partial route loading)
- In strict route-cache mode, malformed route payload now throws explicit `InvalidConfigurationException` with route entry context
- Cache write failure exceptions now include captured filesystem error reason for both route cache and discovery class map cache
- Method-level route validation now primarily happens during extraction; runtime pipeline checks remain as defense-in-depth
- `RoutingAttributesConfig::fromRootConfig()` refactored into focused internal parsers without behavior change
- Extraction-time type validation is stricter for advanced signatures: union return types must be fully `ResponseInterface`-compatible and intersection request parameter types must be `ServerRequestInterface`-compatible
