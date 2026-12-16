<?php

namespace PHPNomad\FrankenPhp\Integration\Stores;

use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * Keeps one current Request and Response pair in plain object properties.
 *
 * The container holds one instance per worker thread, because each FrankenPHP
 * thread boots its own copy of the app. No static state is involved.
 */
class SingleSlotRequestStore implements CurrentRequestStore
{
    protected ?Request $request = null;

    protected ?Response $response = null;

    public function __construct(protected RequestResponseFactory $factory)
    {
    }

    /** @inheritDoc */
    public function begin(): void
    {
        $this->end();
        $this->request = $this->factory->createRequest();
        $this->response = $this->factory->createResponse();
    }

    /** @inheritDoc */
    public function end(): void
    {
        $this->request = null;
        $this->response = null;
    }

    /** @inheritDoc */
    public function isActive(): bool
    {
        return $this->request !== null && $this->response !== null;
    }

    /** @inheritDoc */
    public function getRequest(): Request
    {
        if ($this->request === null || $this->response === null) {
            $this->begin();
        }

        /** @var Request */
        return $this->request;
    }

    /** @inheritDoc */
    public function getResponse(): Response
    {
        if ($this->request === null || $this->response === null) {
            $this->begin();
        }

        /** @var Response */
        return $this->response;
    }
}
