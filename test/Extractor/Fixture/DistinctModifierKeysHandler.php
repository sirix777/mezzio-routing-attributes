<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

final class DistinctModifierKeysHandler
{
    #[Get('/distinct-keys')]
    #[TestAttributeModifier(defaults: [
        'x' => 1,
    ])]
    #[SecondTestAttributeModifier([
        'y' => 2,
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
