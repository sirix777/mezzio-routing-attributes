<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Integration\Fixture;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/optional/:id?', 'http.optional')]
final readonly class HttpOptionalHandler implements RequestHandlerInterface
{
    #[HttpModifier]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new JsonResponse([
            'id'    => $request->getAttribute('id'),
            'plain' => $request->getAttribute('plain'),
        ]);
    }
}
