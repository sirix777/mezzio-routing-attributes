<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[MiddlewareModifierA(['class.a'])]
#[Get('/prioritized', middleware: ['route.mw'])]
final class PrioritizedModifiersHandler implements RequestHandlerInterface
{
    #[MiddlewareModifierB(['method.b1', 'method.b2'])]
    #[AggregatingTestAttributeModifier('query', 'mapper', 'mapper.unique')]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
