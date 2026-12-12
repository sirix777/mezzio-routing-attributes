<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Attribute;
use Sirix\Mezzio\Routing\Contracts\AggregatingRouteAttributeModifierInterface;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class RewritingAggregatingModifier implements AggregatingRouteAttributeModifierInterface
{
    public function __construct(private string $key, private ?string $value) {}

    public function getMiddleware(): array
    {
        return [];
    }

    public function getDefaults(): array
    {
        return [];
    }

    public function mergeDefaults(array $defaults): array
    {
        if (null === $this->value) {
            unset($defaults[$this->key]);

            return $defaults;
        }

        return [
            ...$defaults,
            $this->key => $this->value,
        ];
    }

    public function getUniqueMiddleware(): array
    {
        return [];
    }
}
