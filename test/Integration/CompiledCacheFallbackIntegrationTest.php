<?php

declare(strict_types=1);

namespace SirixTest\Mezzio\Routing\Attributes\Integration;

use Laminas\ServiceManager\ServiceManager;
use Mezzio\Router\RouteCollector;
use Mezzio\Router\RouterInterface;
use PHPUnit\Framework\TestCase;
use Sirix\Mezzio\Routing\Attributes\AttributeRouteProvider;
use Sirix\Mezzio\Routing\Attributes\Cache\RouteCacheGenerator;
use Sirix\Mezzio\Routing\Attributes\Command\ConsoleRegistrationPolicy;
use Sirix\Mezzio\Routing\Attributes\Config\RoutingAttributesConfig;
use Sirix\Mezzio\Routing\Attributes\ConfigProvider;
use SirixTest\Mezzio\Routing\Attributes\Extractor\Fixture\PrioritizedModifiersHandler;

use function bin2hex;
use function count;
use function file_get_contents;
use function file_put_contents;
use function is_file;
use function random_bytes;
use function sys_get_temp_dir;
use function unlink;
use function var_export;

final class CompiledCacheFallbackIntegrationTest extends TestCase
{
    private string $cacheFile;

    protected function setUp(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/routing-fallback-' . bin2hex(random_bytes(8)) . '.php';
    }

    protected function tearDown(): void
    {
        if (is_file($this->cacheFile)) {
            unlink($this->cacheFile);
        }
    }

    public function testArtifactFailingBeforeAnyRouteFallsBackAndIsRewritten(): void
    {
        file_put_contents($this->cacheFile, "<?php\n\nreturn [\n"
            . "    'format_version' => " . RouteCacheGenerator::FORMAT_VERSION . ",\n"
            . "    'config_fingerprint' => " . var_export(RoutingAttributesConfig::fromRootConfig($this->config())->cacheFingerprint(), true) . ",\n"
            . "    'register' => static function(\$collector, \$pipelineFactory): void { throw new \\RuntimeException('broken artifact'); },\n"
            . "];\n");

        self::assertSame(1, $this->registeredRouteCount());
        self::assertStringNotContainsString('broken artifact', (string) file_get_contents($this->cacheFile));
        self::assertSame(1, $this->registeredRouteCount());
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'routing_attributes' => [
                'classes'  => [PrioritizedModifiersHandler::class],
                'handlers' => [
                    'mode' => 'callable',
                ],
                'cache'    => [
                    'enabled' => true,
                    'file'    => $this->cacheFile,
                ],
            ],
        ];
    }

    /**
     * Boots a fresh container, so the artifact is loaded from disk on every call.
     */
    private function registeredRouteCount(): int
    {
        $container = new ServiceManager((new ConfigProvider(new ConsoleRegistrationPolicy(false, false)))->getDependencies());
        $container->setService('config', $this->config());

        $collector = new RouteCollector($this->createStub(RouterInterface::class));
        $container->get(AttributeRouteProvider::class)->registerRoutes($collector);

        return count($collector->getRoutes());
    }
}
