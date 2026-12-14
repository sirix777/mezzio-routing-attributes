<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/aggregating-removes')]
final class AggregatingRemovesKeyHandler implements RequestHandlerInterface
{
    #[TestAttributeModifier(defaults: [
        'k' => 'plain',
    ])]
    #[RewritingAggregatingModifier('k', null)]
    #[SecondTestAttributeModifier([
        'k' => 'second',
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
