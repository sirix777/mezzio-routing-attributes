<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[MiddlewareModifierA(['class.a'])]
final class PrioritizedModifiersHandler
{
    #[Get('/prioritized', middleware: ['route.mw'])]
    #[MiddlewareModifierB(['method.b1', 'method.b2'])]
    #[AggregatingTestAttributeModifier('query', 'mapper', 'mapper.unique')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
