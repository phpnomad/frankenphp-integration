<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Di\Interfaces\CanSetContainer;
use PHPNomad\Di\Traits\HasSettableContainer;
use PHPNomad\Loader\Interfaces\Loadable;

/**
 * Breaks rule 1: resolves a service that injects Response during load().
 */
class EagerAppInitializer implements Loadable, CanSetContainer
{
    use HasSettableContainer;

    public function load(): void
    {
        $this->container->get(BootMiddleware::class);
    }
}
