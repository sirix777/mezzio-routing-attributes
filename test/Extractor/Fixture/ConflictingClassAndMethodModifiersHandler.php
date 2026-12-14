<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[TestAttributeModifier(defaults: [
    'format' => 'json',
])]
#[Get('/conflict-class-method')]
final class ConflictingClassAndMethodModifiersHandler implements RequestHandlerInterface
{
    #[SecondTestAttributeModifier([
        'format' => 'csv',
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
