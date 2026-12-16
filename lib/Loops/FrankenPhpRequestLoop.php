<?php

namespace PHPNomad\FrankenPhp\Integration\Loops;

use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;

/**
 * Waits for requests with FrankenPHP's frankenphp_handle_request().
 */
class FrankenPhpRequestLoop implements RequestLoop
{
    protected bool $started = false;

    /**
     * Returns true when this process is a FrankenPHP worker. FrankenPHP sets
     * FRANKENPHP_WORKER for worker scripts only, so classic mode, php-fpm and
     * the CLI all return false.
     */
    public static function isAvailable(): bool
    {
        return function_exists('frankenphp_handle_request')
            && !empty($_SERVER['FRANKENPHP_WORKER']);
    }

    /** @inheritDoc */
    public function next(callable $handler): bool
    {
        if (!$this->started) {
            // Keep the worker alive when a client drops its connection.
            ignore_user_abort(true);
            $this->started = true;
        }

        return (bool) \frankenphp_handle_request($handler);
    }
}
