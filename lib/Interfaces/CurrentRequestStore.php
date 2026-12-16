<?php

namespace PHPNomad\FrankenPhp\Integration\Interfaces;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * Holds the concrete Request and Response for the request in progress.
 *
 * FrankenPHP runs one request per thread at a time, and each thread has its
 * own PHP runtime, so one slot is enough. A runtime that serves several
 * requests in one thread at once would swap only the implementation of this
 * interface.
 */
interface CurrentRequestStore
{
    /**
     * Starts a new request. Builds a fresh Request and Response and makes
     * them the current pair, replacing any pair left from before.
     *
     * Implementations should refuse a Request or Response that is the same
     * object as the previous request's, because sharing it is the leak this
     * package exists to stop.
     */
    public function begin(): void;

    /**
     * Ends the current request and drops the current pair.
     */
    public function end(): void;

    /**
     * Returns true while a request is in progress.
     */
    public function isActive(): bool;

    /**
     * Returns the Request for the request in progress.
     *
     * If no request is in progress, the store starts one first. This keeps
     * code that runs outside the worker loop, such as CLI commands and tests,
     * working.
     */
    public function getRequest(): Request;

    /**
     * Returns the Response for the request in progress.
     *
     * If no request is in progress, the store starts one first.
     */
    public function getResponse(): Response;
}
