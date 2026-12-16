<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use BadMethodCallException;
use PHPNomad\Auth\Interfaces\User;
use PHPNomad\FrankenPhp\Integration\Factories\CallbackRequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Stores\SingleSlotRequestStore;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPUnit\Framework\TestCase;

class PassThroughRequestTest extends TestCase
{
    private SingleSlotRequestStore $store;

    private PassThroughRequest $request;

    protected function setUp(): void
    {
        $this->store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => AppRequest::fromGlobals(),
            fn() => new AppResponse()
        ));
        $this->request = new PassThroughRequest($this->store);
    }

    protected function tearDown(): void
    {
        $_GET = [];
        unset($_SERVER['HTTP_ORIGIN']);
    }

    public function testReadsTheRequestInProgress(): void
    {
        $_GET = ['name' => 'first'];
        $_SERVER['HTTP_ORIGIN'] = 'https://a.example';
        $this->store->begin();

        $this->assertSame('first', $this->request->getParam('name'));
        $this->assertTrue($this->request->hasParam('name'));
        $this->assertSame('https://a.example', $this->request->getHeader('origin'));
        $this->assertSame(['name' => 'first'], $this->request->getParams());

        $_GET = ['name' => 'second'];
        unset($_SERVER['HTTP_ORIGIN']);
        $this->store->end();
        $this->store->begin();

        $this->assertSame('second', $this->request->getParam('name'));
        $this->assertNull($this->request->getHeader('origin'));
    }

    public function testWritesReachTheCurrentRequestOnly(): void
    {
        $this->store->begin();
        $this->request->setParam('added', 1);
        $this->request->setHeader('x-added', 'yes');
        $this->assertSame(1, $this->store->getRequest()->getParam('added'));

        $this->request->removeParam('added');
        $this->assertFalse($this->request->hasParam('added'));

        $this->store->begin();
        $this->assertNull($this->request->getHeader('x-added'));
        $this->assertSame('', $this->request->getBody());
        $this->assertNull($this->request->getUser());
    }

    public function testCloneIsIndependent(): void
    {
        $_GET = ['name' => 'original'];
        $this->store->begin();

        $copy = clone $this->request;
        $copy->setParam('name', 'changed');

        $this->assertSame('original', $this->request->getParam('name'));
        $this->assertSame('changed', $copy->getParam('name'));

        $this->store->begin();
        $this->assertSame('changed', $copy->getParam('name'), 'The copy no longer follows the store.');
    }

    public function testForwardsExtraPublicMethods(): void
    {
        $this->store->begin();
        $user = $this->createMock(User::class);

        $result = $this->request->setUser($user);

        $this->assertSame($this->request, $result);
        $this->assertSame($user, $this->request->getUser());
    }

    public function testUnknownMethodThrows(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->request->doesNotExist();
    }
}
