<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Response;

interface SendableResponse extends Response
{
    public function send(): void;
}
