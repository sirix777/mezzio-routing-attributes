<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Sirix\Mezzio\Routing\Attributes\Exception\InvalidServiceDefinitionException;
use Sirix\Mezzio\Routing\Attributes\MethodInvokerMiddleware;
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

    public function testReturnsMethodInvokerMiddlewareForRegularClassIfMethodIsProcess(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $service  = new readonly class($response) {
            public function __construct(private ResponseInterface $response) {}

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $this->response;
            }
        };

        $result = $this->resolver->resolve('service', $service, 'process');

        self::assertInstanceOf(MethodInvokerMiddleware::class, $result);
    }

    public function testReturnsMethodInvokerMiddlewareIfServiceIsMiddlewareButMethodIsNotProcess(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $service  = new readonly class($response) implements MiddlewareInterface {
            public function __construct(private ResponseInterface $response) {}

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $this->response;
            }

            public function custom(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request);
            }
        };

        $result = $this->resolver->resolve('service', $service, 'custom');

        self::assertInstanceOf(MethodInvokerMiddleware::class, $result);

        // Verification of execution:
        $request  = $this->createStub(ServerRequestInterface::class);
        $handler  = $this->createMock(RequestHandlerInterface::class);
        $response = $this->createStub(ResponseInterface::class);
        $handler->expects(self::once())->method('handle')->with($request)->willReturn($response);

        $result->process($request, $handler);
    }

    public function testThrowsWhenServiceIsNotAnObject(): void
    {
        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', 'not-an-object', 'process');
    }

    public function testThrowsWhenMethodDoesNotExist(): void
    {
        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', new class {}, 'missing');
    }

    public function testThrowsWhenMethodIsNotPublic(): void
    {
        $service = new class {
            protected function hidden(): string
            {
                return 'hidden';
            }
        };

        $this->expectException(InvalidServiceDefinitionException::class);

        $this->resolver->resolve('service', $service, 'hidden');
    }
}
