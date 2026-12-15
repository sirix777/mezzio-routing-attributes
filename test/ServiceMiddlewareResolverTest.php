<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidServiceDefinitionException;
use Sirix\Mezzio\Routing\Attributes\RequestHandlerMiddleware;
use Sirix\Mezzio\Routing\Attributes\ServiceMiddlewareResolver;

final class ServiceMiddlewareResolverTest extends TestCase
{
    private ServiceMiddlewareResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ServiceMiddlewareResolver();
    }

    public function testReturnsServiceDirectlyIfItIsMiddlewareAndMethodIsProcess(): void
    {
        $service = $this->createStub(MiddlewareInterface::class);
        $result  = $this->resolver->resolve('service', $service, 'process');

        self::assertSame($service, $result);
    }

    public function testReturnsRequestHandlerMiddlewareIfServiceIsRequestHandlerAndMethodIsHandle(): void
    {
        $service = $this->createStub(RequestHandlerInterface::class);
        $result  = $this->resolver->resolve('service', $service, 'handle');

        self::assertInstanceOf(RequestHandlerMiddleware::class, $result);
    }

    public function testThrowsWhenServiceIsNotAnObject(): void
    {
        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', 'not-an-object', 'process');
    }

    public function testThrowsWhenServiceDoesNotMatchTheRequestedMethod(): void
    {
        $service = new readonly class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        };

        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', $service, 'custom');
    }

    public function testThrowsWhenServiceHasNeitherPsr15Interface(): void
    {
        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', new class {}, 'process');
    }
}
