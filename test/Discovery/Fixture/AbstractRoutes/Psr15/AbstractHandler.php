<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Discovery\Fixture\AbstractRoutes\Psr15;

use Laminas\Diactoros\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Attribute\Get;

#[Get('/inherited')]
abstract class AbstractHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return (new Response())->withHeader('X-Handler', static::class);
    }
}
