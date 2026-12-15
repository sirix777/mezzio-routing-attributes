# Mezzio Routing Attributes

[![Latest Stable Version](http://poser.pugx.org/sirix/mezzio-routing-attributes/v)](https://packagist.org/packages/sirix/mezzio-routing-attributes)
[![Total Downloads](http://poser.pugx.org/sirix/mezzio-routing-attributes/downloads)](https://packagist.org/packages/sirix/mezzio-routing-attributes)
[![Latest Unstable Version](http://poser.pugx.org/sirix/mezzio-routing-attributes/v/unstable)](https://packagist.org/packages/sirix/mezzio-routing-attributes)
[![License](http://poser.pugx.org/sirix/mezzio-routing-attributes/license)](https://packagist.org/packages/sirix/mezzio-routing-attributes)
[![PHP Version Require](http://poser.pugx.org/sirix/mezzio-routing-attributes/require/php)](https://packagist.org/packages/sirix/mezzio-routing-attributes)

Attribute-based route registration for Mezzio applications.

Releases follow semantic versioning for the public API documented below. Upgrading from `1.x`? See [Upgrading to 2.0](#upgrading-to-20).

## Installation

```bash
composer require sirix/mezzio-routing-attributes
```

Requires PHP 8.3–8.6. On PHP 8.6, `mezzio/mezzio-router` 4.3 or newer is required: 3.x and 4.0–4.2 do not allow PHP 8.6.

Optional CLI command registration requires console packages:

```bash
composer require laminas/laminas-cli symfony/console
```

Install `mezzio/mezzio-tooling` only when you want integration with Mezzio's upstream `mezzio:routes:list` command.

## Status

This package provides:

- PHP 8 route attributes (`Route`, `Get`, `Post`, `Put`, `Patch`, `Delete`, `Any`)
- Class-level route attributes on PSR-15 request handlers and middleware
- Route provider registration via `RouteCollectorInterface`
- Optional route middleware stacks in attributes (`middleware: [...]`)
- Optional class discovery from configured directories
- Compiled route cache artifact (`require`-based)
- CLI commands:
  - `routing-attributes:routes:list`
  - `routing-attributes:cache:clear`
  - `routing-attributes:cache:warmup`

## Stability and Public API

The stable public API for `2.x` is:

- Route attributes:
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Route`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Get`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Post`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Put`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Patch`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Delete`
  - `Sirix\Mezzio\Routing\Attributes\Attribute\Any`
- Configuration keys under `routing_attributes`:
  - `classes`
  - `duplicate_strategy`
  - `override_mezzio_routes_list_command`
  - `route_list.classic_routes_middleware_display`
  - `modifier_priorities`
  - `discovery.enabled`
  - `discovery.paths`
  - `discovery.strategy`
  - `discovery.psr4.mappings`
  - `cache.enabled`
  - `cache.file`
  - `cache.release`
  - `cache.write_on_miss`
- Route table (see [Route Table](#route-table)):
  - `Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver::resolve()`
  - `Sirix\Mezzio\Routing\Attributes\RouteDefinition` (its public readonly properties)
- Exception types under `Sirix\Mezzio\Routing\Attributes\Exception\`, as types to catch (their named constructors are internal)
- Extension contract for custom route metadata attributes:
  - `Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface`
- Package integration entry point:
  - `Sirix\Mezzio\Routing\Attributes\ConfigProvider`
- CLI command names and documented options:
  - `routing-attributes:routes:list`
  - `routing-attributes:cache:clear`
  - `routing-attributes:cache:warmup`

All other source classes are marked `@internal`. They are implementation details and may change in a minor release when needed to keep the documented API working.

`Route` is public because it is the generic route attribute and the base class for the package HTTP-method attributes. For custom route metadata, prefer `RouteAttributeModifierInterface`; extending `Route` in application code is not a supported extension point.

Recommended production mode:

- use an explicit `classes` list;
- enable compiled cache;
- build the cache explicitly during deploy with `routing-attributes:cache:warmup`;
- reload long-running workers after the newly built artifact is active.

## Configuration

Production default (performance-first):

```php
return [
    'routing_attributes' => [
        'classes' => [
            App\Handler\PingHandler::class,
        ],
        'duplicate_strategy' => 'throw', // throw|ignore
        'override_mezzio_routes_list_command' => false,
        'modifier_priorities' => [], // modifier class => int, higher runs earlier
        'route_list' => [
            'classic_routes_middleware_display' => 'upstream', // upstream|resolved
        ],
        'discovery' => [
            'enabled' => false,
            'paths' => [],
            'strategy' => 'token', // token|psr4
            'psr4' => [
                'mappings' => [], // namespace => path, as in Composer autoload.psr-4
            ],
        ],
        'cache' => [
            'enabled' => true,
            'file' => 'data/cache/mezzio-routing-attributes.php',
            // Set to a unique application build/release identifier in production.
            'release' => null,
            // Set to false when the runtime must never write the artifact (warm it during deploy).
            'write_on_miss' => true,
        ],
    ],
];
```

`duplicate_strategy` decides what happens when two attribute routes share a name or a path with overlapping methods: `throw` (default) fails route extraction; `ignore` keeps the route that comes first (configured `classes` order, then discovery order) and drops the later one. Each dropped route is logged as a `warning` (`Ignored duplicate attribute route.`) with `reason`, `path`, `methods`, `name`, `handler`, and `kept_handler`, when a PSR-3 logger is available (see [logging](#optional-cache-failure-logging-with-sirixmonolog)). Duplicates are resolved only while routes are extracted (a cache miss or `routing-attributes:cache:warmup`), so with a warm cache these warnings appear during warmup, not at runtime. Check them: a dropped route may be the one carrying authentication or authorization attributes.

Supported `routing_attributes.cache` keys:

- `enabled` (`bool`)
- `file` (`non-empty string`, required when `enabled=true`)
- `release` (`null|non-empty string`, optional): an application-controlled deployment/release identifier.
- `write_on_miss` (`bool`, optional, default `true`): whether a cache miss at runtime writes a new artifact. With `false`, a miss extracts routes in memory only, without creating directories, writing files, or logging write errors; only `routing-attributes:cache:warmup` writes the artifact.

Load `Sirix\Mezzio\Routing\Attributes\ConfigProvider` in your application's configuration aggregator (accept automatic registration if offered by the installer). It registers the package's own factories; application handlers, middleware service IDs, and specification factory service IDs must still resolve through your PSR-11 container. A class listed in `routing_attributes.classes` is not automatically registered as a container service. Keep application classes autoloadable and configure their services/factories or aliases in the container.

## Optional CLI Support

CLI command registration is enabled only when the optional console dependencies are installed.

```bash
composer require laminas/laminas-cli symfony/console
```

When `mezzio/mezzio-tooling` is available, the package can decorate the upstream routes list command. Without it, only the `routing-attributes:*` commands are registered; the package no longer registers a `mezzio:routes:list` alias. Without a tooling config loader, `routing-attributes:routes:list` loads `config/routes.php` relative to the working directory, so run it from the application root.

With tooling installed, set `routing_attributes.override_mezzio_routes_list_command=true` to replace the upstream `mezzio:routes:list` display with this package's attribute-aware command. The default `false` keeps the upstream command; `routing-attributes:routes:list` remains available separately. A plain Symfony Console application needs manual command registration; automatic registration uses Laminas CLI.

```bash
php vendor/bin/laminas routing-attributes:routes:list --format=json --sort=path
php vendor/bin/laminas routing-attributes:routes:list --sort=name --has-name=orders.
php vendor/bin/laminas routing-attributes:routes:list --has-path=/orders --has-middleware=RequireTenant --supports-method=get
```

For this package's command (and its enabled override), `--sort` accepts `name` (the default) or `path`. Name and path filters match literal, case-sensitive prefixes; middleware matches a literal, case-insensitive substring of the displayed middleware pipeline. All active filters combine with AND. The method filter is case-insensitive and includes routes allowing any method, provided they also satisfy the other filters. These semantics do not describe the unmodified upstream tooling command.

JSON output is an array of objects with string fields `name`, `path`, `methods`, and `middleware`. `methods` is comma-separated (for example, `"GET,POST"`); an ANY route retains `"methods": ""`, also shown as an empty table cell. This representation is preserved for existing JSON consumers; an empty methods string means all methods are allowed.

## Discovery Behavior

- If `discovery.enabled=false`, only explicit `classes` are used.
- If `discovery.enabled=true`, classes are discovered from `discovery.paths`.
- If compiled cache is enabled and its artifact is a usable regular file with matching format and fingerprint, discovery is skipped on boot.
- Prefer discovery for development or cache warmup, not as the main production boot path.
- Discovery keeps non-abstract PSR-15 classes (request handlers or middleware); plain classes are skipped (a plain class listed explicitly in `classes` fails extraction). Route attributes are read from the class itself and are not inherited, so repeat them on each concrete class.
- Explicit `classes` may still name an abstract class when the container binds that service ID to a concrete implementation; classes with private constructors are also allowed when a factory supplies them.
- `strategy=token` parses PHP files without requiring PSR-4 path mappings.
- `strategy=psr4` resolves class names from `discovery.psr4.mappings`, written as `namespace => path` exactly as in Composer `autoload.psr-4` (a trailing `\` on the namespace and a trailing `/` on the path are accepted). Files under `discovery.paths` that no mapping covers are skipped, as Composer does; use `strategy=token` if you need them scanned. A file is kept only when it declares the class its path maps to, so non-class files under a mapping (`bootstrap.php`, `functions.php`) are never included. That check tokenizes each mapped file, so without the compiled cache `psr4` costs about as much as `token`; narrowing `discovery.paths` to the directories that hold handlers keeps uncached boots fast. Mapping paths are compared with the discovered file paths as written, so write `discovery.paths` and mapping paths in the same form (`./src` and `src` never match); relative paths are relative to the working directory. With overlapping mappings, the longest path wins. An invalid mapping entry throws `InvalidConfigurationException`: a key that is not a valid namespace (typically a 1.x `path => namespace` entry such as `'src/Foo' => 'App\Foo'`; swap key and value), two namespaces mapped to the same path, or a mapping path that is neither inside nor around any `discovery.paths` entry (such as a 1.x `'src' => 'App'`, or `./src` against `src`).

## Compiled Cache Behavior

- Each artifact includes a format version and a fingerprint of the effective route-producing configuration, the optional `cache.release` identifier, and the installed version of this package. If either does not match, it is a cache miss, so updating this package invalidates existing artifacts: warm the cache again after `composer update`.
- If `cache.enabled=true` and the artifact matches, routes are registered from compiled cache.
- If a matching artifact throws while registering routes before it has added any route, and the error is not a Mezzio router exception (such as a clash with a route registered earlier, which extraction would hit again), it is treated as a cache miss: routes are extracted instead (and the artifact is rewritten unless `cache.write_on_miss=false`). If it fails after adding routes, boot fails with `RuntimeException`, because registering again would duplicate routes.
- If the file is missing, invalid, or stale, routes are extracted/discovered and, unless `cache.write_on_miss=false`, the package attempts to rebuild it.
- Cache writes are best-effort: write failures do not break application boot, but they leave the next boot on the non-compiled path.
- Write failures are sent to `Psr\Log\LoggerInterface` only when both `psr/log` is installed and that service is registered in the application container.
- Cache format is optimized for startup speed and keeps middleware pipeline resolution lazy per service.
- The package rejects symlink cache targets and existing non-regular target files when writing. It does not manage cache-file ownership, `chmod`, ACLs, release paths, or runtime-vs-deploy policy.
- With compiled cache enabled, route defaults must be recursively scalar, `null`, or arrays. Closures, resources, objects, and recursive array structures are rejected before routes are registered. Without compiled cache, defaults remain unrestricted.

## Cache Operations

Build the artifact deliberately during deploy:

```bash
php vendor/bin/laminas routing-attributes:cache:warmup
```

The warmup command resolves configured and discovered route classes directly and does not reuse an existing artifact or boot your application. It requires `cache.enabled=true` and uses the configured `cache.file` path.

A successful warmup validates route structure and writes the artifact. It does not instantiate route handlers or middleware, resolve their specification factories, or execute arbitrary container factory logic. Verify service wiring and application behavior with HTTP tests as well as warmup; factory failures may otherwise appear only on the first request.

Set `cache.release` to a unique immutable build or release ID and change it for every deployment that can change route classes, attributes, middleware, or route modifiers. This package intentionally does not hash application source files at runtime: doing so would require rediscovery/reflection on every cache hit and still could not reliably model all autoloaded route dependencies. When `cache.release` is omitted, only the package format and effective routing configuration invalidate the artifact; use that omission only for development or single-user environments.

Clear a compiled cache file only when your deployment process owns that operation:

```bash
php vendor/bin/laminas routing-attributes:cache:clear
```

Override file path:

```bash
php vendor/bin/laminas routing-attributes:cache:clear --file=data/cache/custom-routes.php
```

`--file` bypasses the configured cache path and deletes the exact path supplied. Treat it as a deploy-only administrative override; never construct it from untrusted input.

A PHP cache artifact is executable code. With the default `cache.write_on_miss=true`, the runtime user writes the artifact itself on a miss whenever the cache directory is writable by that user (writes to a read-only directory fail best-effort and are logged), and anyone who can write there can make the application run their code. For production we recommend the strict setup: set `cache.write_on_miss=false`, warm the artifact during deploy, and use a release-specific, deploy-owned cache directory that the runtime user can only read. In either setup, never place the artifact in upload or other shared-writable locations: pathname checks cannot make a directory writable by an attacker safe from replacement races.

On POSIX systems, `tempnam()` creates the temporary artifact with mode `0600`, and the atomic rename preserves that mode. When deploy and runtime use different users, the application must explicitly grant the runtime user read access after warmup through its own group or ACL policy.

### Optional cache-failure logging with `sirix/monolog`

[`sirix/monolog`](https://packagist.org/packages/sirix/monolog) registers `Psr\Log\LoggerInterface` for its default logger service, so the cache package will use it automatically:

```bash
composer require sirix/monolog
```

Configure a real handler as described in the [`sirix/monolog` documentation](https://github.com/sirix777/sirix-monolog/blob/main/README.md); its default logger is a no-op. This package logs cache write failures at the `error` level with `operation`, `cache_file`, and filesystem-error context, and an artifact that fails to register and falls back to extraction at the `warning` level with `operation`, `cache_file`, and `exception`. Routes dropped by `duplicate_strategy=ignore` are logged at the `warning` level too.

Recommended sequence: deploy the new release, run `routing-attributes:cache:warmup`, activate the release/artifact, then reload long-running workers. If a deployment must delete a cache file, do so only as the deploy user and immediately warm a replacement; avoid deleting an artifact still used by live workers.

In RoadRunner/Swoole-style runtimes, reload workers after a newly warmed artifact is active.

With `opcache.validate_timestamps=0`, PHP-FPM keeps serving its cached copy of an artifact that the CLI warmup rewrote at the same path: opcache is per SAPI, so the warmup's invalidation does not reach PHP-FPM. Warm into a new, release-specific path, or reload PHP-FPM (or invalidate the path inside it) after warmup.

## Basic Usage

Response examples use `Laminas\Diactoros\Response\JsonResponse`; install `laminas/laminas-diactoros` if it is not already available, or substitute your application's PSR-7 response implementation. Register each example handler as a container service and add it to `routing_attributes.classes` (or discovery).

Attribute routes are registered by a delegator when the container creates `Mezzio\Router\RouteCollector`, so they are added **before** the routes in `config/routes.php`. A router that picks the first registered match among overlapping patterns therefore prefers the attribute route, and a `config/routes.php` entry that repeats an attribute route's name, or path and method, is rejected by Mezzio's duplicate-route detection (enabled by default). `duplicate_strategy` only resolves duplicates among attribute routes, not clashes with `config/routes.php`.

Route attributes go on the class of a PSR-15 request handler or middleware. A request handler route is dispatched to `handle()`, a middleware route to `process()`; a class implementing both uses `handle()`. A route attribute on any method fails route extraction with `InvalidRouteDefinitionException`.

```php
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/ping', name: 'ping')]
final class PingHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new JsonResponse(['ping' => 'pong']);
    }
}
```

## Custom Attribute Modifiers

You can create route-related attributes in your own package by implementing
`Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface`.

Example custom attribute:

```php
namespace Acme\Routing\Attribute;

use Acme\Middleware\RequireTenantMiddleware;
use Attribute;
use Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class RequireTenant implements RouteAttributeModifierInterface
{
    public function __construct(private string $tenantHeader = 'x-tenant-id') {}

    public function getMiddleware(): array
    {
        return [RequireTenantMiddleware::class];
    }

    public function getDefaults(): array
    {
        return ['tenant_header' => $this->tenantHeader];
    }
}
```

Usage with route attributes:

Register `OrdersHandler::class` and `Acme\Middleware\RequireTenantMiddleware::class` as container services, and include the handler in `routing_attributes.classes` or discovery.

```php
use Acme\Routing\Attribute\RequireTenant;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/orders', name: 'orders.list')]
#[RequireTenant('x-tenant-id')]
final class OrdersHandler implements RequestHandlerInterface
{
    #[RequireTenant('x-org-id')]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new JsonResponse(['orders' => []]);
    }
}
```

`RequireTenantMiddleware` is application-provided: the attribute only adds middleware and options, and does not itself validate a tenant or grant authorization. The `handle()` modifier's `tenant_header` option overrides the class modifier's value; propagation of options to a request depends on the router as described below.

### Repeatable Aggregating Modifiers

`Sirix\Mezzio\Routing\Contracts\AggregatingRouteAttributeModifierInterface` is an opt-in extension for a repeatable modifier whose defaults must accumulate and whose middleware must run once. It extends `RouteAttributeModifierInterface` and adds:

- `mergeDefaults(array $defaults): array`, which receives defaults accumulated by earlier modifiers and returns the next defaults value;
- `getUniqueMiddleware(): array`, a map from a non-empty stable identity key to a middleware service ID or `MiddlewareSpecification`.

For an aggregating modifier, put its route-option accumulation in `mergeDefaults()`; its legacy `getDefaults()` result is not shallow-merged. Class modifiers are processed before the modifiers of the handler method (`handle()` or `process()`), and declaration order is retained within each target. A repeated identity key with the same normalized service or `MiddlewareSpecification::signature()` adds one middleware entry. `signature()` is the canonical, collision-free identity of a specification's service, factory, and arguments. A repeated key that identifies different middleware fails route extraction, rather than choosing one silently. Service IDs and `MiddlewareSpecification` values are different identities even if their textual values resemble each other.

This behavior is deliberately opt-in: existing `RouteAttributeModifierInterface` implementations keep their shallow default merge and may still add duplicate middleware entries. Middleware remains lazy; extraction, registration, and cache warmup do not resolve middleware or handler services.

This package requires `sirix/mezzio-routing-contracts ^1.3`, which exposes this interface and the canonical specification identity. Automatic multi-`MapRequest` integration requires a compatible `sirix/mezzio-valinor-request-mapper ^3.0`; mapper 3.0 has not yet been released.

### Middleware Order and Modifier Merging

For a route, incoming middleware runs in this order:

1. Middleware from the route attribute (`middleware: [...]`), in declaration order.
2. Middleware from the class modifier attributes, then from the modifier attributes on `handle()` (or `process()` for middleware), ordered by [`modifier_priorities`](#ordering-modifier-middleware) (higher first); equal or unconfigured priorities keep class-before-method declaration order.
3. The handler (or middleware) itself.

A class may carry several route attributes; each one produces its own route sharing the same modifiers. Order within each middleware array is preserved. A modifier class may override its own defaults: a modifier on `handle()`/`process()` overrides the same modifier class on the class, and a later repeated modifier overrides an earlier one on the same target. Two different modifier classes that write the same default key on one route fail route extraction with `InvalidRouteDefinitionException`. Duplicate middleware entries remain separate pipeline entries.

Route and modifier attributes on the class are read from the selected class and are not inherited from its parent (PHP does not inherit class attributes into reflection of the child). Modifiers on an inherited `handle()` are still read; a method that overrides it must repeat them. A modifier attribute on any other method of a route class (inherited and trait methods count too), including `process()` of a class that implements both PSR-15 interfaces, fails route extraction with `InvalidRouteDefinitionException`.

### Ordering Modifier Middleware

By default, modifier middleware runs in declaration order, so a route's behavior depends on how its attributes are arranged. An application can fix the order with `routing_attributes.modifier_priorities`, a map from modifier class name to integer:

- a higher number runs earlier; a modifier class that is not listed has priority `0`;
- equal priorities keep declaration order (class before handler method, top to bottom, and the order inside one modifier's `getMiddleware()`);
- an aggregating modifier's unique middleware uses that modifier's priority;
- classes are matched by exact name (a leading `\` is ignored); configured classes do not have to be installed;
- middleware declared in route attributes (`middleware: [...]`) still runs first, and route defaults are not affected;
- the map is part of the compiled cache fingerprint, so changing it rebuilds the artifact.

Without this key, the order is unchanged. The priorities are an application decision rather than a package one, because only the application sees every installed modifier. A recommended setup for the sirix packages:

```php
'modifier_priorities' => [
    \Sirix\Mezzio\Authentication\Attribute\Authenticated::class => 300,
    \Sirix\Mezzio\Authentication\Attribute\GuestOnly::class     => 300,
    \Sirix\Mezzio\Rbac\Attribute\Can::class                     => 200,
    \Sirix\Mezzio\Valinor\Attribute\MapRequest::class           => 100,
],
```

Authentication runs first, so anonymous clients never reach request validation, and RBAC sees the authenticated actor.

## Middleware Specifications

Attribute modifiers may return `MiddlewareSpecification` entries from `getMiddleware()` in
addition to service-id strings. A specification names the middleware service, a container
factory, and scalar-only arguments for that factory:

```php
use Psr\Container\ContainerInterface;
use Psr\Http\Server\MiddlewareInterface;
use Sirix\Mezzio\Routing\Contracts\MiddlewareFactoryInterface;
use Sirix\Mezzio\Routing\Contracts\MiddlewareSpecification;

public function getMiddleware(): array
{
    return [new MiddlewareSpecification(
        ProfileMiddleware::class,
        ProfileMiddlewareFactory::class,
        ['profile' => 'admin'],
    )];
}

final class ProfileMiddlewareFactory implements MiddlewareFactoryInterface
{
    public function create(ContainerInterface $container, MiddlewareSpecification $specification): MiddlewareInterface
    {
        return new ProfileMiddleware($specification->arguments['profile']);
    }
}
```

Specifications require a non-empty factory service ID; `null` and `''` are rejected during
route extraction, before cache generation or writing. For middleware without a factory, use
a service-id string instead. Factory IDs may be container aliases and need not be class names;
IDs are preserved verbatim. Structural validation does not resolve services or execute factories.

The factory is fetched from the application container and invoked lazily on the first request,
matching the existing service-id middleware path. `MiddlewareSpecification` arguments must be
scalars, `null`, or nested arrays of those values: route-cache artifacts use `var_export()` and
rehydrate specifications through `__set_state()`. See
[`sirix/mezzio-routing-contracts`](https://github.com/sirix777/mezzio-routing-contracts) for the
complete contract API.

The `getMiddleware()` fragment above belongs inside a modifier attribute. `ProfileMiddleware` and its factory are application classes: import their actual namespaces and register the factory service in the container. The specification's middleware class is constructed by that factory and does not also need a service registration unless the factory chooses to fetch it from the container.

### Route Defaults and Placeholders

The `getDefaults()` method supplies Mezzio route options. Whether these options become placeholder defaults or request attributes depends on the selected router adapter; this package only passes them through to Mezzio `Route::setOptions()`.

Example with an optional parameter using `sirix/mezzio-radixrouter` 3.2.3+:

Configure the Radix adapter as your application's `Mezzio\Router\RouterInterface`, and register `ExportHandler::class` in the container and the route class list. This example uses `Laminas\Diactoros\Response\JsonResponse` (install `laminas/laminas-diactoros` if your application uses another response implementation).

```php
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;
use Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface;

#[\Attribute]
final readonly class DefaultFormat implements RouteAttributeModifierInterface
{
    public function __construct(private string $format = 'html') {}

    public function getMiddleware(): array
    {
        return [];
    }

    public function getDefaults(): array
    {
        return ['format' => $this->format];
    }
}

#[Get('/export/:format?')]
#[DefaultFormat('json')]
final class ExportHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $format = $request->getAttribute('format');

        return new JsonResponse(['format' => $format]);
    }
}
```

Notes:

- a route merges the class modifiers with those of its handler method (`handle()`, or `process()` for middleware);
- a modifier class may override its own keys (handler method over class, later over earlier on one target);
- two different modifier classes writing the same key on one route fail route extraction with `InvalidRouteDefinitionException`; aggregating modifiers may transform accumulated defaults in `mergeDefaults()`, but a key they add cannot be overwritten by a different plain modifier;
- prefix package-owned option keys with a package namespace (for example, `acme.tenant.header`); keep bare names only for router placeholder defaults such as `format` above;
- middleware from modifiers is appended after middleware declared in `Route`/`Get` attributes.
- defaults are passed unchanged to Mezzio `Route::setOptions()`; consult your adapter for the meaning.
- the route option key `sirix_routing_attributes.middleware_display` is package-owned: it holds generated middleware display metadata for route-list commands and is always overwritten by the package, so modifier defaults cannot override it. This key is not a supported customization API.
- integration tests use `sirix/mezzio-radixrouter` 3.2.3+: its parameter syntax is `:id` and `:id?` (for example, `/export/:format?`). Starting with 3.2.3, route defaults are merged into matched route parameters, so a missing optional parameter receives the default value as a request attribute. Path-captured values take precedence over defaults. Other router adapters have their own placeholder syntax and option handling; this is not a cross-adapter guarantee. Here `/export` returns `{"format":"json"}` and `/export/csv` returns `{"format":"csv"}`.
- when compiled cache is enabled, defaults are limited to cache-compatible values described in [Compiled Cache Behavior](#compiled-cache-behavior).

Integration tests exercise real `ServiceManager`, `RouteCollector`, routing and dispatch middleware with the Radix adapter in both uncached and prewarmed modes. Registration and warmup do not instantiate route services. On the first request, each lazy middleware wrapper resolves its service or specification factory result once and reuses it on subsequent requests; ServiceManager sharing also applies to service instances. Middleware must keep request-specific state in the request or local variables. Each pipeline invocation receives the current downstream handler, including when middleware invokes it more than once.

Routes with the same handler service, handler method, and middleware stack can share one pipeline, even when their paths differ. Resolved instances live as long as their lazy wrappers, including across requests in long-running workers; container non-sharing settings do not cause an already-resolved wrapper to fetch a fresh instance. Keep handlers and middleware free of stored per-request state, including tenant identity, authorization decisions, and request/response objects.

## Route Table

`Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver` is registered in the container. `resolve()` returns a `list<RouteDefinition>`: the configured `classes` plus discovered classes, extracted and passed through `duplicate_strategy`. It never reads or writes the compiled cache and does not instantiate handlers. Each `RouteDefinition` exposes the readonly properties `path`, `methods`, `handlerService`, `handlerMethod` (`handle` or `process`), `middlewareServices`, `name`, and `defaults`. Use it, for example, to assert in a test that every route carries the middleware your application requires:

```php
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\RouteDefinitionResolver;

final class RouteTableTest extends TestCase
{
    public function testEveryRouteHasMiddleware(): void
    {
        $container = require __DIR__ . '/../config/container.php';
        $routes = $container->get(RouteDefinitionResolver::class)->resolve();

        self::assertNotSame([], $routes);

        foreach ($routes as $route) {
            self::assertNotSame([], $route->middlewareServices, $route->path);
        }
    }
}
```

## Upgrading to 2.0

2.0 supports route attributes on PSR-15 classes only. Review these changes:

- **Method routes became class routes.** Move the route attribute from the method to the class, and make the routed method `handle()` of a `RequestHandlerInterface` (or `process()` of a `MiddlewareInterface`). Modifier attributes on `handle()`/`process()` keep working; a modifier on any other method (for example on a former action method, or on `process()` of a class that is also a request handler) now fails extraction. A route attribute on any method now fails extraction with `InvalidRouteDefinitionException`. Plain (non-PSR-15) classes are no longer supported: discovery skips them, while a plain class listed explicitly in `classes` fails extraction.
- **Inherited method routes fail.** In 1.x a method route declared on a parent or abstract class was inherited by its children. In 2.0 that fails extraction; put the route attribute on each concrete PSR-15 class (PHP does not inherit class attributes).
- **Delete removed config keys.** `routing_attributes.handlers` and `routing_attributes.discovery.psr4.fallback_to_token` now throw `InvalidConfigurationException` whenever present, whatever the value. The 0.x options (`lazy_service_resolution`, `discovery.class_map_cache`, `cache.mode`, `cache.backend`, `cache.strict`, `cache.write_fail_strategy`) are now simply ignored.
- **PSR-4 mappings are `namespace => path`**, as in Composer `autoload.psr-4`. Configs already written that way start working. Swap key and value in **every** mapping written for 1.x (`path => namespace`). With `strategy=psr4` validation rejects a key that cannot be a namespace (`'src/Foo' => 'App\Foo'`) and a mapping path that shares no directory with `discovery.paths` (`'src' => 'App'` with `paths: ['src']`), so most unswapped entries fail at boot; an entry whose value happens to name a directory inside `discovery.paths` still passes, so check `routing-attributes:routes:list` after upgrading. Two namespaces mapped to the same path are also rejected. Files that no mapping covers are skipped (use `strategy=token` to scan them). Write `discovery.paths` and the mapping paths in the same form (`./src` and `src` never match); relative paths are relative to the working directory.
- **CLI.** `mezzio:routes:list` is no longer registered by this package when `mezzio/mezzio-tooling` is absent; use `routing-attributes:routes:list`. Without a tooling config loader it loads `config/routes.php` relative to the working directory.
- **Removed internals.** `AttributeRouteProvider::DUPLICATE_STRATEGY_*`, the deprecated `RouteMiddlewareDisplayResolver` constant, the deprecated config parsers, the legacy modifier bridge, `MethodInvokerMiddleware`, and `MethodSignatureValidator`. `ServiceMiddlewareResolver` is no longer a container service.
- **Dependencies.** `mezzio/mezzio-router` `^4.1`, `psr/http-message` `^2.0`, `psr/container` `^2.0`, `sirix/mezzio-routing-contracts` `^1.3`.
- **Warm the cache** with `routing-attributes:cache:warmup` after upgrading: the package version is part of the artifact fingerprint, so existing artifacts are treated as a miss.

## Benchmarks

Run:

```bash
composer benchmark
composer benchmark-threshold
```

### Methodology

The original v1 figures were removed: they ran warm-cache iterations in the same PHP process after warmup, allowing `RouteCacheLoader` to return its process-static artifact. That excluded the PHP artifact `require` from the measured path.

The current benchmarks measure cold-start behavior more faithfully:

- cache-hit and no-cache samples run in separate PHP processes;
- cache-hit timing includes loading the generated PHP artifact with `require`;
- the threshold benchmark generates temporary corpora with real `#[Route]` attributes;
- its no-cache path measures class loading, reflection, attribute parsing, validation, normalization, and route registration;
- its cache-hit path uses the pre-warmed artifact for the same route corpus;
- every threshold sample verifies that it registered exactly the requested number of routes.
- large `unique` and `mixed` corpora pass their class inventory through a private JSON manifest rather than the child-process command line, so the default range remains valid beyond the platform argument-length limit.

The threshold benchmark compares uncached extraction with the one production artifact format. Its default `mixed` corpus models one handler with shared routes plus single-route handlers; set `BENCHMARK_PROFILE=shared`, `unique`, or `mixed` to select a corpus.

The route-provider benchmark's discovery-configured cache-hit scenarios intentionally skip discovery: a valid artifact is expected to bypass it.

### Current reference measurements

Local alternating fresh-process run, `41` samples, PHP `8.2.32`. These are registration/bootstrap microbenchmarks, not an HTTP latency claim.

| Corpus | Routes | Result |
|---|---:|---|
| `shared` | 12,800 | compiled `30.6591 ms` vs no-cache `62.4985 ms` (50.94% faster) |
| `mixed` | 3,200 | compiled `11.5022 ms` vs no-cache `28.5560 ms` (59.72% faster) |
| `unique` | 3,200 | compiled `13.3335 ms` vs no-cache `40.4937 ms` (67.07% faster) |

The common registration primitive is an intentional maintainability trade-off. Its isolated previous comparison at 12,800 routes showed `+7.8%` on cold registration and `8.47 ms` → `9.56 ms` (+12.9%) for the compiled loop, with memory effectively unchanged. We retain it because cold and cached registration share one semantic implementation; reconsider only if a stable CI performance budget or a representative production profile makes that cost material.

### Running a focused comparison

Results are host-sensitive microbenchmarks, not an end-to-end HTTP latency claim. Run a focused comparison on the target host with:

```bash
BENCHMARK_ITERATIONS=41 BENCHMARK_ROUTE_COUNTS=16,17 \
  BENCHMARK_PROFILE=mixed composer benchmark-threshold
```

Run test coverage with PCOV:

```bash
composer coverage
```

The coverage command requires the `pcov` PHP extension and runs PHPUnit with `pcov.enabled=1` and `pcov.directory=src`.

## Troubleshooting

- Service not found: register handler/action class in container.
- Route changes are not visible: build a new cache with `routing-attributes:cache:warmup` before activating the release.
- In long-running workers (RoadRunner/Swoole), reload/restart workers after the new artifact is active.
- Cache warmup fails: verify that the deployment user owns the configured cache path and can write its directory; the package intentionally does not alter ownership, mode bits, or ACLs.
