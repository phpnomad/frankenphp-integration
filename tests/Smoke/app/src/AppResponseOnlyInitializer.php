<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;

/** Negative control only: puts the app's Response back after the platform. */
class AppResponseOnlyInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [AppResponse::class => Response::class];
    }
}
