<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[ConflictingUniqueMiddlewareModifier('request.mapper', 'mapper', 'first.factory', [
    'mode' => 'first',
])]
#[Get('/conflicting-specification', name: 'conflicting.specification')]
final class ConflictingSpecificationUniqueMiddlewareHandler implements RequestHandlerInterface
{
    #[ConflictingUniqueMiddlewareModifier('request.mapper', 'mapper', 'second.factory', [
        'mode' => 'second',
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented in test fixture.');
    }
}
