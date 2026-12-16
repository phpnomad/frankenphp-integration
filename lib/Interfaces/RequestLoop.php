<?php

namespace PHPNomad\FrankenPhp\Integration\Interfaces;

/**
 * Waits for the next request and runs the handler for it.
 *
 * In FrankenPHP worker mode this wraps frankenphp_handle_request(). Outside
 * worker mode it runs the handler once. Tests use their own implementation to
 * feed several requests through one worker.
 */
interface RequestLoop
{
    /**
     * Runs $handler for the next request.
     *
     * @param callable(): void $handler
     * @return bool True if the worker should wait for another request, false
     *              if it should stop.
     */
    public function next(callable $handler): bool;
}
