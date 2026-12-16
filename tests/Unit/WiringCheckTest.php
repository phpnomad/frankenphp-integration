<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppInitializer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\BootMiddleware;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EagerAppInitializer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EventsInitializer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ScriptedRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendableAppInitializer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendableAppResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendablePassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendableResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestContainer;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Bootstrapper;
use PHPUnit\Framework\TestCase;

class WiringCheckTest extends TestCase
{
    private function runOnce(TestContainer $container, callable $handler = null, int $requests = 1): int
    {
        return (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop(array_fill(0, $requests, []))))
            ->run($handler ?? function (): void {
            });
    }

    public function testDetectsAnAppInterfaceThatIsNotPassedAsAnExtraAbstract(): void
    {
        // Case (b): the app binds its Response under SendableResponse too, and
        // does not tell the platform.
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new EventsInitializer(),
            new SendableAppInitializer(),
            new FrankenPhpInitializer(fn() => new AppRequest(), fn() => new SendableAppResponse())
        ))->load();

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage(SendableResponse::class . ' resolves to ' . SendableAppResponse::class);

        $this->runOnce($container);
    }

    public function testAcceptsTheAppInterfaceWhenItIsPassedAsAnExtraAbstract(): void
    {
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new EventsInitializer(),
            new SendableAppInitializer(),
            new FrankenPhpInitializer(
                fn() => new AppRequest(),
                fn() => new SendableAppResponse(),
                [],
                [SendableResponse::class],
                PassThroughRequest::class,
                SendablePassThroughResponse::class
            )
        ))->load();

        $this->assertSame(2, $this->runOnce($container, null, 2));
    }

    public function testDetectsAnExtraAbstractThatALaterBindingTookBack(): void
    {
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new EventsInitializer(),
            new SendableAppInitializer(),
            new FrankenPhpInitializer(
                fn() => new AppRequest(),
                fn() => new SendableAppResponse(),
                [],
                [SendableResponse::class],
                PassThroughRequest::class,
                SendablePassThroughResponse::class
            )
        ))->load();
        $container->bind(SendableAppResponse::class, SendableResponse::class);

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage(SendableResponse::class . ' resolves to ' . SendableAppResponse::class);

        $this->runOnce($container);
    }

    public function testDetectsAFactoryThatReturnsOneSharedObject(): void
    {
        $shared = new AppResponse();
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new EventsInitializer(),
            new AppInitializer(),
            new FrankenPhpInitializer(fn() => new AppRequest(), fn() => $shared)
        ))->load();

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('The response factory returned the same');

        $this->runOnce($container);
    }

    /**
     * Case (a) cannot be detected. An object built during an earlier
     * initializer's load() keeps the app's Response, and the container has no
     * way to list what it built before the platform rebound Response. This
     * test pins that limit down so the README stays honest about it.
     */
    public function testCannotDetectAnObjectBuiltBeforeThePlatformLoaded(): void
    {
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new EventsInitializer(),
            new AppInitializer(),
            new EagerAppInitializer(),
            new FrankenPhpInitializer(fn() => new AppRequest(), fn() => new AppResponse())
        ))->load();

        $statuses = [];
        $handled = $this->runOnce($container, function () use ($container, &$statuses): void {
            $middleware = $container->get(BootMiddleware::class);
            $statuses[] = $middleware->response->getStatus();
            $middleware->response->setStatus(503);
        }, 2);

        $this->assertSame(2, $handled, 'The runner starts. It cannot see the early object.');
        $this->assertInstanceOf(AppResponse::class, $container->get(BootMiddleware::class)->response);
        $this->assertSame([200, 503], $statuses, 'Request 2 sees the status request 1 set.');
    }
}
