<?php

namespace PHPNomad\FrankenPhp\Integration\Http;

use BadMethodCallException;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\Http\Interfaces\Response;

/**
 * A Response that forwards every call to the current request's Response.
 *
 * The container builds this object once and keeps it for the life of the
 * worker. Every class that injects Response gets this object, and every call
 * on it reaches the Response that belongs to the request in progress. So a
 * controller the container built during the first request still writes to the
 * right Response during the thousandth.
 *
 * Cloning gives an independent copy. `clone $response` clones the current
 * inner Response and detaches the copy from the store, so the copy keeps its
 * own state after the request moves on. That matches what classic mode does
 * for code such as phpnomad/framework's GetByIdController.
 *
 * Public methods that the app's Response has beyond the interface, such as
 * send(), are forwarded through __call().
 */
class PassThroughResponse implements Response
{
    /**
     * Set only on a clone. A detached copy no longer follows the store.
     */
    protected ?Response $detached = null;

    public function __construct(protected CurrentRequestStore $store)
    {
    }

    /**
     * Returns the Response this object forwards to right now.
     */
    protected function inner(): Response
    {
        return $this->detached ?? $this->store->getResponse();
    }

    /** @inheritDoc */
    public function setStatus(int $code)
    {
        $this->inner()->setStatus($code);

        return $this;
    }

    /** @inheritDoc */
    public function getStatus(): int
    {
        return $this->inner()->getStatus();
    }

    /** @inheritDoc */
    public function setHeader(string $name, string $value)
    {
        $this->inner()->setHeader($name, $value);

        return $this;
    }

    /** @inheritDoc */
    public function getHeader(string $name)
    {
        return $this->inner()->getHeader($name);
    }

    /**
     * @return array<string, mixed>
     */
    public function getHeaders(): array
    {
        return $this->inner()->getHeaders();
    }

    /** @inheritDoc */
    public function setBody(string $body)
    {
        $this->inner()->setBody($body);

        return $this;
    }

    /** @inheritDoc */
    public function setJson($data)
    {
        $this->inner()->setJson($data);

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getJson(): array
    {
        return $this->inner()->getJson();
    }

    /** @inheritDoc */
    public function getBody(): string
    {
        return $this->inner()->getBody();
    }

    /** @inheritDoc */
    public function setError(string $message, int $code = 400)
    {
        $this->inner()->setError($message, $code);

        return $this;
    }

    /** @inheritDoc */
    public function getErrorMessage(): ?string
    {
        return $this->inner()->getErrorMessage();
    }

    /** @inheritDoc */
    public function getResponse()
    {
        return $this->inner()->getResponse();
    }

    /**
     * Forwards a method the interface does not declare, such as send().
     *
     * @param array<int|string, mixed> $arguments
     * @return mixed The inner method's result, or this object when the inner
     *               method returned its own object, so fluent calls stay on
     *               the pass-through.
     */
    public function __call(string $name, array $arguments)
    {
        $inner = $this->inner();

        if (!is_callable([$inner, $name])) {
            throw new BadMethodCallException(
                sprintf('Call to undefined method %s::%s()', get_class($inner), $name)
            );
        }

        $result = $inner->$name(...$arguments);

        return $result === $inner ? $this : $result;
    }

    /**
     * Detaches the copy from the store and gives it its own clone of the
     * current Response.
     */
    public function __clone()
    {
        $this->detached = clone $this->inner();
    }
}
