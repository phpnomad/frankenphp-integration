<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Factories\CallbackRequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Stores\SingleSlotRequestStore;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPUnit\Framework\TestCase;

class SingleSlotRequestStoreTest extends TestCase
{
    public function testBeginBuildsAFreshPairEachTime(): void
    {
        $built = 0;
        $store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            function () use (&$built) {
                $built++;

                return new AppRequest();
            },
            fn() => new AppResponse()
        ));

        $store->begin();
        $firstRequest = $store->getRequest();
        $firstResponse = $store->getResponse();
        $store->begin();

        $this->assertSame(2, $built);
        $this->assertNotSame($firstRequest, $store->getRequest());
        $this->assertNotSame($firstResponse, $store->getResponse());
    }

    public function testEndDropsThePair(): void
    {
        $store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => new AppRequest(),
            fn() => new AppResponse()
        ));

        $store->begin();
        $this->assertTrue($store->isActive());
        $response = $store->getResponse();

        $store->end();
        $this->assertFalse($store->isActive());
        $this->assertNotSame($response, $store->getResponse(), 'A read after end() starts a new pair.');
    }

    public function testRefusesAFactoryThatReturnsTheSameResponseTwice(): void
    {
        $shared = new AppResponse();
        $store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => new AppRequest(),
            fn() => $shared
        ));

        $store->begin();
        $store->end();

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('The response factory returned the same');
        $store->begin();
    }

    public function testRefusesAFactoryThatReturnsTheSameRequestTwice(): void
    {
        $shared = new AppRequest();
        $store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => $shared,
            fn() => new AppResponse()
        ));

        $store->begin();

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('The request factory returned the same');
        $store->begin();
    }

    public function testNewObjectsThatReuseAFreedObjectIdAreAccepted(): void
    {
        $store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => new AppRequest(),
            fn() => new AppResponse()
        ));

        // PHP reuses the id of a freed object, so a check on ids alone would
        // fail here. The store holds the previous objects weakly instead.
        for ($i = 0; $i < 1000; $i++) {
            $store->begin();
            $store->end();
        }

        $this->assertFalse($store->isActive());
    }
}
