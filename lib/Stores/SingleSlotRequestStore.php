<?php

namespace PHPNomad\FrankenPhp\Integration\Stores;

use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use WeakReference;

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

    /**
     * The previous request's objects, held weakly. They let begin() notice a
     * factory that hands out the same object twice without keeping the old
     * objects alive.
     *
     * @var WeakReference<Request>|null
     */
    protected ?WeakReference $previousRequest = null;

    /**
     * @var WeakReference<Response>|null
     */
    protected ?WeakReference $previousResponse = null;

    public function __construct(protected RequestResponseFactory $factory)
    {
    }

    /**
     * @inheritDoc
     * @throws WorkerConfigurationException When a factory returns the same
     *         object it returned for the previous request.
     */
    public function begin(): void
    {
        $this->end();

        $request = $this->factory->createRequest();
        $response = $this->factory->createResponse();

        if ($this->previousRequest !== null && $this->previousRequest->get() === $request) {
            throw new WorkerConfigurationException(sprintf(
                'The request factory returned the same %s object as the previous request, so requests would '
                . 'share it. The factory must construct a new object every time, for example '
                . 'fn() => Request::fromGlobals(), and must not resolve it from the container.',
                get_class($request)
            ));
        }

        if ($this->previousResponse !== null && $this->previousResponse->get() === $response) {
            throw new WorkerConfigurationException(sprintf(
                'The response factory returned the same %s object as the previous request, so requests would '
                . 'share it. The factory must construct a new object every time, for example '
                . 'fn() => new Response(), and must not resolve it from the container.',
                get_class($response)
            ));
        }

        $this->request = $request;
        $this->response = $response;
        $this->previousRequest = WeakReference::create($request);
        $this->previousResponse = WeakReference::create($response);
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
