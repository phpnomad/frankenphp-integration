<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Response;

/**
 * Injects Response and is built while the app boots, which the rules forbid.
 */
class BootMiddleware
{
    public function __construct(public Response $response)
    {
    }
}
