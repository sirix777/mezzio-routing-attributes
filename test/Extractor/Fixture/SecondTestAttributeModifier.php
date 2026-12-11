<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Attribute;
use Sirix\Mezzio\Routing\Contracts\RouteAttributeModifierInterface;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class SecondTestAttributeModifier implements RouteAttributeModifierInterface
{
    /**
     * @param array<string, mixed> $defaults
     */
    public function __construct(private array $defaults = []) {}

    public function getMiddleware(): array
    {
        return [];
    }

    public function getDefaults(): array
    {
        return $this->defaults;
    }
}
