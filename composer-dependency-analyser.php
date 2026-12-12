<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

return $config
    ->ignoreErrorsOnPackages(
        [
            'laminas/laminas-cli',
            'psr/log',
            'symfony/console',
        ],
        [ErrorType::DEV_DEPENDENCY_IN_PROD]
    )
    // OPcache is optional: RouteCacheStorage invalidates the artifact only when opcache_invalidate() exists.
    ->ignoreErrorsOnExtension('ext-zend-opcache', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreUnknownClasses([
        // These providers are exercised with their real packages in isolated compatibility jobs.
        Mezzio\ConfigProvider::class,
        Mezzio\Tooling\ConfigProvider::class,
        Mezzio\Tooling\Routes\ConfigLoaderInterface::class,
        Mezzio\Tooling\Routes\ListRoutesCommand::class,
    ]);
