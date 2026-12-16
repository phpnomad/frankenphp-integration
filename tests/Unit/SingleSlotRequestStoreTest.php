<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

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
}
