<?php

namespace Smoke;

use PHPNomad\Di\Interfaces\CanReset;

/** Per-request state in a container object, made resettable. */
class TenantHolder implements CanReset
{
    public ?string $tenant = null;

    public function reset(): void
    {
        $this->tenant = null;
    }
}
