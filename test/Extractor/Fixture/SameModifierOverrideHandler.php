<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[SecondTestAttributeModifier([
    'a' => 'class',
])]
#[Get('/same-modifier')]
final class SameModifierOverrideHandler implements RequestHandlerInterface
{
    #[SecondTestAttributeModifier([
        'a' => 'method',
        'b' => 'first',
    ])]
    #[SecondTestAttributeModifier([
        'b' => 'second',
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
