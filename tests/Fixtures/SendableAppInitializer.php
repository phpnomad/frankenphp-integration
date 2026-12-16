<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;

/**
 * Binds the app's concrete Response under an app interface as well, as a
 * service kernel with its own Response interface would.
 */
class SendableAppInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            AppRequest::class => Request::class,
            SendableAppResponse::class => [Response::class, SendableResponse::class],
        ];
    }
}
