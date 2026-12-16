<?php

namespace PHPNomad\FrankenPhp\Integration\Interfaces;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * Builds the app's own concrete Request and Response for one request.
 *
 * The package does not know which classes an app uses. The app supplies them
 * through this factory, usually by passing two callables to
 * FrankenPhpInitializer.
 *
 * Both methods must construct a new object on every call. Never return an
 * object from the container, because the container returns the same object
 * every time and every request would then share it.
 */
interface RequestResponseFactory
{
    /**
     * Builds the Request for the request that just started. FrankenPHP
     * refreshes the superglobals for each request in worker mode, so a
     * fromGlobals() style constructor is safe here.
     */
    public function createRequest(): Request;

    /**
     * Builds a fresh, empty Response.
     */
    public function createResponse(): Response;
}
