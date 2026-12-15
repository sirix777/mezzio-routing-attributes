<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Mezzio\Router\Exception\ExceptionInterface as RouterExceptionInterface;
use Mezzio\Router\RouteCollectorInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheGenerator;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheLoader;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheStorage;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteRegistrarCacheInterface;
use Throwable;

use function count;
use function is_file;

/**
 * @internal
 */
final readonly class CompiledRouteRegistrarCache implements RouteRegistrarCacheInterface
{
    public function __construct(
        private string $cacheFile,
        private RouteCacheGenerator $cacheGenerator,
        private RouteCacheStorage $cacheStorage,
        private RouteCacheLoader $cacheLoader,
        private string $configFingerprint = '',
        private ?LoggerInterface $logger = null
    ) {}

    public function registerRoutes(RouteCollectorInterface $collector, MiddlewarePipelineFactory $pipelineFactory): bool
    {
        if (! is_file($this->cacheFile)) {
            return false;
        }

        try {
            $artifact = $this->cacheLoader->load($this->cacheFile, $this->configFingerprint);
        } catch (Throwable) {
            return false;
        }

        if (null === $artifact) {
            return false;
        }

        $registeredBefore = count($collector->getRoutes());

        try {
            $registrar = $artifact['register'];
            $registrar($collector, $pipelineFactory);
        } catch (Throwable $error) {
            // Nothing reached the collector yet, so extraction can still register every route once. Router
            // errors (e.g. a clash with a route registered earlier) would recur on extraction, so they still fail.
            if (! $error instanceof RouterExceptionInterface && count($collector->getRoutes()) === $registeredBefore) {
                try {
                    $this->logger?->warning('Compiled route cache artifact failed to register; falling back to route extraction.', [
                        'operation'  => 'register',
                        'cache_file' => $this->cacheFile,
                        'exception'  => $error,
                    ]);
                } catch (Throwable) {
                    // Logging is optional and must never interfere with application boot.
                }

                return false;
            }

            throw new RuntimeException('Failed to register compiled routes: ' . $error->getMessage(), $error->getCode(), $error);
        }

        return true;
    }

    /**
     * @param list<RouteDefinition> $routes
     */
    public function save(array $routes): bool
    {
        $content = $this->cacheGenerator->generate($routes, $this->configFingerprint);

        if (! $this->cacheStorage->save($this->cacheFile, $content)) {
            return false;
        }

        $this->cacheLoader->forget($this->cacheFile);

        return true;
    }
}
