<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

final class AggregatingRemovesKeyHandler
{
    #[Get('/aggregating-removes')]
    #[TestAttributeModifier(defaults: [
        'k' => 'plain',
    ])]
    #[RewritingAggregatingModifier('k', null)]
    #[SecondTestAttributeModifier([
        'k' => 'second',
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Not implemented: ' . $request->getMethod());
    }
}
