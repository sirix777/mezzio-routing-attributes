<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

final class ConflictingMethodModifiersHandler
{
    #[Get('/conflict-method')]
    #[TestAttributeModifier(defaults: [
        'format' => 'json',
    ])]
    #[SecondTestAttributeModifier([
        'format' => 'csv',
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
