<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Integration;

use Laminas\ServiceManager\ServiceManager;
use Mezzio\Router\RouteCollector;
use Mezzio\Router\RouterInterface;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\AttributeRouteProvider;
use Sirix\Mezzio\Routing\Attributes\Command\ConsoleRegistrationPolicy;
use Sirix\Mezzio\Routing\Attributes\ConfigProvider;
use Sirix\Mezzio\Routing\Attributes\RouteMiddlewareDisplay;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\MiddlewareModifierB;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PrioritizedModifiersHandler;

use function bin2hex;
use function is_file;
use function random_bytes;
use function sys_get_temp_dir;
use function unlink;

final class ModifierPrioritiesIntegrationTest extends TestCase
{
    private string $cacheFile;

    protected function setUp(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/routing-priorities-' . bin2hex(random_bytes(8)) . '.php';
    }

    protected function tearDown(): void
    {
        if (is_file($this->cacheFile)) {
            unlink($this->cacheFile);
        }
    }

    public function testCompiledArtifactKeepsPriorityOrder(): void
    {
        $expected = 'route.mw -> method.b1 -> method.b2 -> class.a -> mapper.unique -> '
            . PrioritizedModifiersHandler::class . '::index';
        $priorities = [
            MiddlewareModifierB::class => 10,
        ];

        self::assertSame($expected, $this->registeredDisplay($priorities));
        self::assertFileExists($this->cacheFile);
        self::assertSame($expected, $this->registeredDisplay($priorities));
    }

    public function testChangingPrioritiesInvalidatesArtifact(): void
    {
        $this->registeredDisplay([
            MiddlewareModifierB::class => 10,
        ]);
        self::assertFileExists($this->cacheFile);

        self::assertSame(
            'route.mw -> class.a -> method.b1 -> method.b2 -> mapper.unique -> '
            . PrioritizedModifiersHandler::class . '::index',
            $this->registeredDisplay([])
        );
    }

    /**
     * Registers routes through a fresh container, so a valid artifact is loaded from disk.
     *
     * @param array<string, int> $priorities
     */
    private function registeredDisplay(array $priorities): string
    {
        $container = new ServiceManager((new ConfigProvider(new ConsoleRegistrationPolicy(false, false)))->getDependencies());
        $container->setService('config', [
            'routing_attributes' => [
                'classes'             => [PrioritizedModifiersHandler::class],
                'handlers'            => [
                    'mode' => 'callable',
                ],
                'modifier_priorities' => $priorities,
                'cache'               => [
                    'enabled' => true,
                    'file'    => $this->cacheFile,
                ],
            ],
        ]);

        $collector = new RouteCollector($this->createStub(RouterInterface::class));
        $container->get(AttributeRouteProvider::class)->registerRoutes($collector);

        $routes = $collector->getRoutes();
        self::assertCount(1, $routes);

        $display = $routes[0]->getOptions()[RouteMiddlewareDisplay::ROUTE_OPTION_MIDDLEWARE_DISPLAY] ?? null;
        self::assertIsString($display);

        return $display;
    }
}
