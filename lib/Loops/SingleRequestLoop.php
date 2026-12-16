<?php

namespace PHPNomad\FrankenPhp\Integration\Loops;

use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;
use PHPNomad\FrankenPhp\Integration\Interfaces\ServesOneRequest;

/**
 * Runs the handler once and stops.
 *
 * WorkerRunner uses this outside FrankenPHP worker mode, so the same entry
 * file serves one request under php-fpm or classic FrankenPHP. Because it
 * implements ServesOneRequest, the runner rethrows a failed request's
 * Throwable to PHP.
 */
class SingleRequestLoop implements RequestLoop, ServesOneRequest
{
    /** @inheritDoc */
    public function next(callable $handler): bool
    {
        $handler();

        return false;
    }
}
