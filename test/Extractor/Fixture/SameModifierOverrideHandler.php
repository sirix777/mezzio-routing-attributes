<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[SecondTestAttributeModifier([
    'a' => 'class',
])]
final class SameModifierOverrideHandler
{
    #[Get('/same-modifier')]
    #[SecondTestAttributeModifier([
        'a' => 'method',
        'b' => 'first',
    ])]
    #[SecondTestAttributeModifier([
        'b' => 'second',
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
