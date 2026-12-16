<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Di\Interfaces\CanReset;

/**
 * An app holder that keeps per-request state, made resettable.
 */
class RequestScopedHolder implements CanReset
{
    public ?string $tenant = null;

    public int $resets = 0;

    public function reset(): void
    {
        $this->tenant = null;
        $this->resets++;
    }
}
