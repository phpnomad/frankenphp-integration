<?php

namespace PHPNomad\FrankenPhp\Integration\Http;

use BadMethodCallException;
use PHPNomad\Auth\Interfaces\User;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\Http\Interfaces\Request;

/**
 * A Request that forwards every call to the current request's Request.
 *
 * The container builds this object once and keeps it for the life of the
 * worker. Any class that injects Request reads the request in progress, not
 * the one that was current when the class was built.
 *
 * Cloning gives an independent copy, detached from the store, in the same way
 * as PassThroughResponse. Public methods beyond the interface are forwarded
 * through __call().
 */
class PassThroughRequest implements Request
{
    /**
     * Set only on a clone. A detached copy no longer follows the store.
     */
    protected ?Request $detached = null;

    public function __construct(protected CurrentRequestStore $store)
    {
    }

    /**
     * Returns the Request this object forwards to right now.
     */
    protected function inner(): Request
    {
        return $this->detached ?? $this->store->getRequest();
    }

    /** @inheritDoc */
    public function getHeader(string $name)
    {
        return $this->inner()->getHeader($name);
    }

    /** @inheritDoc */
    public function setHeader(string $name, $value): void
    {
        $this->inner()->setHeader($name, $value);
    }

    /** @inheritDoc */
    public function getHeaders(): array
    {
        return $this->inner()->getHeaders();
    }

    /** @inheritDoc */
    public function getParam(string $name)
    {
        return $this->inner()->getParam($name);
    }

    /** @inheritDoc */
    public function hasParam(string $name): bool
    {
        return $this->inner()->hasParam($name);
    }

    /** @inheritDoc */
    public function setParam(string $name, $value): void
    {
        $this->inner()->setParam($name, $value);
    }

    /** @inheritDoc */
    public function removeParam(string $name): void
    {
        $this->inner()->removeParam($name);
    }

    /** @inheritDoc */
    public function getBody(): string
    {
        return $this->inner()->getBody();
    }

    /** @inheritDoc */
    public function getParams(): array
    {
        return $this->inner()->getParams();
    }

    /** @inheritDoc */
    public function getUser(): ?User
    {
        return $this->inner()->getUser();
    }

    /**
     * Forwards a method the interface does not declare, such as setUser().
     *
     * @param array<int|string, mixed> $arguments
     * @return mixed The inner method's result, or this object when the inner
     *               method returned its own object.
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
     * current Request.
     */
    public function __clone()
    {
        $this->detached = clone $this->inner();
    }
}
