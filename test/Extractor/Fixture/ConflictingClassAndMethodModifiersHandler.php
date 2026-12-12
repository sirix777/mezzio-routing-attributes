<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[TestAttributeModifier(defaults: [
    'format' => 'json',
])]
final class ConflictingClassAndMethodModifiersHandler
{
    #[Get('/conflict-class-method')]
    #[SecondTestAttributeModifier([
        'format' => 'csv',
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
