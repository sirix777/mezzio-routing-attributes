<?php

declare(strict_types=1);

namespace Sirix\Mezzio\Routing\Attributes;

use Sirix\Mezzio\Routing\Attributes\Discovery\DiscoveredClassesResolverInterface;
use Sirix\Mezzio\Routing\Attributes\Extractor\AttributeRouteExtractorInterface;

use function array_merge;
use function array_unique;
use function array_values;

/**
 * Resolves configured and discovered classes into de-duplicated route definitions.
 */
final readonly class RouteDefinitionResolver
{
    /**
     * @internal get the service from the container
     *
     * @param list<string> $classes
     */
    public function __construct(
        private AttributeRouteExtractorInterface $extractor,
        private DuplicateRouteResolver $duplicateRouteResolver,
        private DiscoveredClassesResolverInterface $discoveredClassesResolver,
        private array $classes
    ) {}

    /**
     * @return list<RouteDefinition>
     */
    public function resolve(): array
    {
        $classes = array_values(array_unique(array_merge(
            $this->classes,
            $this->discoveredClassesResolver->resolve()
        )));

        return $this->duplicateRouteResolver->resolve($this->extractor->extract($classes));
    }
}
