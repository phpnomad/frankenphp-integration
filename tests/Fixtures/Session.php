<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Auth\Interfaces\User;
use PHPNomad\Di\Interfaces\CanReset;

/**
 * A container-held holder that an auth middleware fills during a request.
 */
class Session implements CanReset
{
    public ?User $user = null;

    public function reset(): void
    {
        $this->user = null;
    }
}
