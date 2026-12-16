<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;
use PHPNomad\Logger\Interfaces\LoggerStrategy;

/** The app's bindings, as a service kernel would make them. */
class AppInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            AppRequest::class => Request::class,
            AppResponse::class => Response::class,
            StderrLogger::class => LoggerStrategy::class,
        ];
    }
}
