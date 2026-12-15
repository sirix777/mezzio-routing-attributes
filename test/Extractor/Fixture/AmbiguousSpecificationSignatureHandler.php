<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[ConflictingUniqueMiddlewareModifier('request.mapper', "mapper\0factory", 'actual')]
#[Get('/ambiguous-specification-signature', name: 'ambiguous.specification.signature')]
final class AmbiguousSpecificationSignatureHandler implements RequestHandlerInterface
{
    #[ConflictingUniqueMiddlewareModifier('request.mapper', 'mapper', "factory\0actual")]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented in test fixture.');
    }
}
