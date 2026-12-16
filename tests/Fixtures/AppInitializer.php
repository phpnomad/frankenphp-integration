<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;
use PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * The app's own bindings, loaded before FrankenPhpInitializer, the way a
 * service kernel binds its concrete Request and Response.
 */
class AppInitializer implements HasClassDefinitions
{
    public function __construct(protected bool $withLogger = true)
    {
    }

    public function getClassDefinitions(): array
    {
        $definitions = [
            AppRequest::class => Request::class,
            AppResponse::class => Response::class,
        ];

        if ($this->withLogger) {
            $definitions[TestLogger::class] = LoggerStrategy::class;
        }

        return $definitions;
    }
}
