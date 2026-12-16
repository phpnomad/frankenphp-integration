<?php

namespace PHPNomad\FrankenPhp\Integration\Factories;

use Closure;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * Builds the Request and Response with two callables the app supplies.
 */
class CallbackRequestResponseFactory implements RequestResponseFactory
{
    /**
     * @var Closure(): Request
     */
    protected Closure $createRequest;

    /**
     * @var Closure(): Response
     */
    protected Closure $createResponse;

    /**
     * @param callable(): Request $createRequest Builds the app's Request, for
     *                                            example fn() => Request::fromGlobals().
     * @param callable(): Response $createResponse Builds an empty app Response,
     *                                              for example fn() => new Response().
     */
    public function __construct(callable $createRequest, callable $createResponse)
    {
        $this->createRequest = Closure::fromCallable($createRequest);
        $this->createResponse = Closure::fromCallable($createResponse);
    }

    /** @inheritDoc */
    public function createRequest(): Request
    {
        return ($this->createRequest)();
    }

    /** @inheritDoc */
    public function createResponse(): Response
    {
        return ($this->createResponse)();
    }
}
