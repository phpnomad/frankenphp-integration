<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\Di\Interfaces\Resetter;
use PHPNomad\FrankenPhp\Integration\Events\RequestStarted;
use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Listeners\ResetOnRequestStart;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppInitializer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendablePassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\SendableResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestApp;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestContainer;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Bootstrapper;
use PHPUnit\Framework\TestCase;

class FrankenPhpInitializerTest extends TestCase
{
    public function testLoadedLastItWinsTheRequestAndResponseBindings(): void
    {
        $container = TestApp::boot();

        $this->assertInstanceOf(PassThroughResponse::class, $container->get(Response::class));
        $this->assertInstanceOf(PassThroughRequest::class, $container->get(Request::class));
        $this->assertSame($container, $container->get(Resetter::class));
        $this->assertInstanceOf(CurrentRequestStore::class, $container->get(CurrentRequestStore::class));
        $this->assertInstanceOf(AppResponse::class, $container->get(RequestResponseFactory::class)->createResponse());
    }

    public function testRegistersTheResetListener(): void
    {
        $initializer = new FrankenPhpInitializer(fn() => new AppRequest(), fn() => new AppResponse());

        $this->assertSame([RequestStarted::class => ResetOnRequestStart::class], $initializer->getListeners());
    }

    public function testBindsExtraAbstractsToASubclass(): void
    {
        $container = new TestContainer();
        (new Bootstrapper(
            $container,
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EventsInitializer(),
            new AppInitializer(),
            new FrankenPhpInitializer(
                fn() => new AppRequest(),
                fn() => new AppResponse(),
                [],
                [SendableResponse::class],
                PassThroughRequest::class,
                SendablePassThroughResponse::class
            )
        ))->load();

        $sendable = $container->get(SendableResponse::class);
        $this->assertInstanceOf(SendablePassThroughResponse::class, $sendable);
        $this->assertSame($sendable, $container->get(Response::class), 'One object answers for every bound type.');
    }

    public function testRejectsAnExtraAbstractThePassThroughIsNot(): void
    {
        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('Cannot bind');

        new FrankenPhpInitializer(fn() => new AppRequest(), fn() => new AppResponse(), [], [AppResponse::class]);
    }

    public function testRejectsAPassThroughClassThatDoesNotExtendThePackagesOwn(): void
    {
        $this->expectException(WorkerConfigurationException::class);

        new FrankenPhpInitializer(
            fn() => new AppRequest(),
            fn() => new AppResponse(),
            [],
            [],
            PassThroughRequest::class,
            AppResponse::class
        );
    }
}
