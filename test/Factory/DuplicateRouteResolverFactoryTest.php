<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Factory;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sirix\Mezzio\Routing\Attributes\Factory\DuplicateRouteResolverFactory;
use Sirix\Mezzio\Routing\Attributes\RouteDefinition;
use SirixTest\Mezzio\Routing\Attributes\TestAsset\InMemoryContainer;

final class DuplicateRouteResolverFactoryTest extends TestCase
{
    public function testForwardsOptionalContainerLogger(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $resolver = (new DuplicateRouteResolverFactory())(new InMemoryContainer([
            'config'               => $this->ignoreConfig(),
            LoggerInterface::class => $logger,
        ]));

        self::assertCount(1, $resolver->resolve($this->duplicateRoutes()));
    }

    public function testFailingLoggerServiceIsSkipped(): void
    {
        $inner     = new InMemoryContainer([
            'config' => $this->ignoreConfig(),
        ]);
        $container = new readonly class($inner) implements ContainerInterface {
            public function __construct(private InMemoryContainer $inner) {}

            public function get(string $id): mixed
            {
                if (LoggerInterface::class === $id) {
                    throw new RuntimeException('logger unavailable');
                }

                return $this->inner->get($id);
            }

            public function has(string $id): bool
            {
                return LoggerInterface::class === $id || $this->inner->has($id);
            }
        };

        $resolver = (new DuplicateRouteResolverFactory())($container);

        self::assertCount(1, $resolver->resolve($this->duplicateRoutes()));
    }

    /**
     * @return array<string, mixed>
     */
    private function ignoreConfig(): array
    {
        return [
            'routing_attributes' => [
                'duplicate_strategy' => 'ignore',
            ],
        ];
    }

    /**
     * @return list<RouteDefinition>
     */
    private function duplicateRoutes(): array
    {
        return [
            new RouteDefinition('/one', ['GET'], 'service.a', 'handle', [], 'same'),
            new RouteDefinition('/two', ['GET'], 'service.b', 'handle', [], 'same'),
        ];
    }
}
