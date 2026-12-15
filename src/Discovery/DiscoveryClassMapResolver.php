<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes\Discovery;

use function array_keys;
use function in_array;
use function sort;

/**
 * @internal
 */
final readonly class DiscoveryClassMapResolver implements DiscoveredClassesResolverInterface
{
    /**
     * @param 'psr4'|'token' $strategy
     */
    public function __construct(
        private string $strategy,
        private DiscoveryFileInventory $fileInventory,
        private PhpClassNameParser $classNameParser,
        private Psr4ClassNameResolver $psr4ClassNameResolver,
        private RoutableClassFilter $routableClassFilter
    ) {}

    /**
     * @return list<non-empty-string>
     */
    public function resolve(): array
    {
        $files    = $this->fileInventory->collect();
        $classSet = [];
        foreach ($files as $file) {
            $fileClasses = $this->resolveFileClasses($file);
            foreach ($this->routableClassFilter->filter($fileClasses) as $className) {
                $classSet[$className] = true;
            }
        }

        /** @var list<non-empty-string> $classes */
        $classes = array_keys($classSet);
        sort($classes);

        return $classes;
    }

    /**
     * @return list<non-empty-string>
     */
    private function resolveFileClasses(string $file): array
    {
        if ('psr4' !== $this->strategy) {
            return $this->classNameParser->parse($file);
        }

        $className = $this->psr4ClassNameResolver->resolve($file);

        // A file outside every mapping is not a PSR-4 class; there is no token fallback.
        // The parser check keeps class_exists() from autoloading (including) a file that declares no such class.
        return null !== $className && in_array($className, $this->classNameParser->parse($file), true) ? [$className] : [];
    }
}
