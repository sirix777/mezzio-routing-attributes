<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Attribute;
use Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class MiddlewareModifierA implements RouteAttributeModifierInterface
{
    /**
     * @param list<non-empty-string> $middleware
     */
    public function __construct(private array $middleware) {}

    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    public function getDefaults(): array
    {
        return [];
    }
}
