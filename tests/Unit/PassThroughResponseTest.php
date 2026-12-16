<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use BadMethodCallException;
use PHPNomad\FrankenPhp\Integration\Factories\CallbackRequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Stores\SingleSlotRequestStore;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPUnit\Framework\TestCase;

class PassThroughResponseTest extends TestCase
{
    private SingleSlotRequestStore $store;

    private PassThroughResponse $response;

    protected function setUp(): void
    {
        AppResponse::$sent = [];
        $this->store = new SingleSlotRequestStore(new CallbackRequestResponseFactory(
            fn() => new AppRequest(),
            fn() => new AppResponse()
        ));
        $this->response = new PassThroughResponse($this->store);
    }

    public function testForwardsEveryInterfaceMethodToTheCurrentResponse(): void
    {
        $this->store->begin();
        $result = $this->response
            ->setStatus(202)
            ->setHeader('X-One', 'a')
            ->setBody('plain');

        $this->assertSame($this->response, $result, 'Setters return the pass-through, not the inner object.');
        $inner = $this->store->getResponse();
        $this->assertSame(202, $inner->getStatus());
        $this->assertSame('a', $inner->getHeader('X-One'));
        $this->assertSame(['X-One' => 'a'], $this->response->getHeaders());
        $this->assertSame('plain', $this->response->getBody());

        $this->response->setJson(['ok' => true]);
        $this->assertSame(['ok' => true], $this->response->getJson());
        $this->assertSame('application/json', $this->response->getHeader('Content-Type'));

        $this->response->setError('Nope', 422);
        $this->assertSame(422, $this->response->getStatus());
        $this->assertSame('Nope', $this->response->getErrorMessage());
        $this->assertSame($inner, $this->response->getResponse());
    }

    public function testFollowsTheStoreToTheNextRequest(): void
    {
        $this->store->begin();
        $this->response->setStatus(500)->setHeader('X-Leak', 'yes')->setBody('first');

        $this->store->end();
        $this->store->begin();

        $this->assertSame(200, $this->response->getStatus());
        $this->assertSame([], $this->response->getHeaders());
        $this->assertSame('', $this->response->getBody());
        $this->assertNull($this->response->getHeader('X-Leak'));
    }

    public function testCloneIsIndependentOfTheCurrentResponse(): void
    {
        $this->store->begin();
        $this->response->setHeader('X-Before-Clone', '1');

        $copy = clone $this->response;
        $copy->setStatus(201)->setHeader('X-Copy', 'only');

        $this->assertNotSame($this->response, $copy);
        $this->assertSame('1', $copy->getHeader('X-Before-Clone'), 'The copy starts from the current state.');
        $this->assertNull($this->response->getHeader('X-Copy'), 'Writes to the copy stay on the copy.');
        $this->assertSame(200, $this->response->getStatus());

        $this->response->setHeader('X-After-Clone', '1');
        $this->assertNull($copy->getHeader('X-After-Clone'), 'Writes to the current response stay off the copy.');
    }

    public function testCloneKeepsItsStateAfterTheRequestEnds(): void
    {
        $this->store->begin();
        $copy = clone $this->response;
        $copy->setBody('kept');

        $this->store->end();
        $this->store->begin();

        $this->assertSame('kept', $copy->getBody());
        $this->assertSame('', $this->response->getBody());
        $this->assertNotSame($this->store->getResponse(), $copy->getResponse());
    }

    public function testCloneOfACloneIsAlsoIndependent(): void
    {
        $this->store->begin();
        $first = clone $this->response;
        $first->setBody('first');
        $second = clone $first;
        $second->setBody('second');

        $this->assertSame('first', $first->getBody());
        $this->assertSame('second', $second->getBody());
    }

    public function testForwardsExtraPublicMethodsSuchAsSend(): void
    {
        $this->store->begin();
        $this->response->setStatus(204);
        $this->response->send();

        $this->assertSame([['status' => 204, 'headers' => [], 'body' => '']], AppResponse::$sent);
    }

    public function testExtraFluentMethodsReturnThePassThrough(): void
    {
        $this->store->begin();
        $result = $this->response->withMarker('m');

        $this->assertSame($this->response, $result);
        $this->assertSame('m', $this->response->getHeader('X-Marker'));
    }

    public function testUnknownMethodThrows(): void
    {
        $this->store->begin();
        $this->expectException(BadMethodCallException::class);
        $this->response->doesNotExist();
    }

    public function testStartsARequestOnFirstUseOutsideTheWorker(): void
    {
        $this->assertFalse($this->store->isActive());
        $this->response->setStatus(418);
        $this->assertTrue($this->store->isActive());
        $this->assertSame(418, $this->store->getResponse()->getStatus());
    }
}
