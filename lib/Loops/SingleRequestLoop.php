<?php

namespace PHPNomad\FrankenPhp\Integration\Loops;

use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;

/**
 * Runs the handler once and stops.
 *
 * WorkerRunner uses this outside FrankenPHP worker mode, so the same entry
 * file serves one request under php-fpm or classic FrankenPHP.
 */
class SingleRequestLoop implements RequestLoop
{
    /** @inheritDoc */
    public function next(callable $handler): bool
    {
        $handler();

        return false;
    }
}
