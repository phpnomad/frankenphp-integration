<?php

namespace PHPNomad\FrankenPhp\Integration;

use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * Records which types FrankenPhpInitializer bound to the pass-through
 * classes, so WorkerRunner can check every one of them before it serves.
 */
class PassThroughBindings
{
    /**
     * @param list<class-string> $requestAbstracts Every type bound to the pass-through Request.
     * @param list<class-string> $responseAbstracts Every type bound to the pass-through Response.
     * @param class-string<PassThroughRequest> $requestClass
     * @param class-string<PassThroughResponse> $responseClass
     */
    public function __construct(
        protected array $requestAbstracts = [Request::class],
        protected array $responseAbstracts = [Response::class],
        protected string $requestClass = PassThroughRequest::class,
        protected string $responseClass = PassThroughResponse::class
    ) {
    }

    /**
     * @return list<class-string>
     */
    public function getRequestAbstracts(): array
    {
        return $this->requestAbstracts;
    }

    /**
     * @return list<class-string>
     */
    public function getResponseAbstracts(): array
    {
        return $this->responseAbstracts;
    }

    /**
     * @return class-string<PassThroughRequest>
     */
    public function getRequestClass(): string
    {
        return $this->requestClass;
    }

    /**
     * @return class-string<PassThroughResponse>
     */
    public function getResponseClass(): string
    {
        return $this->responseClass;
    }
}
