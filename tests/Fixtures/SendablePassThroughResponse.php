<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;

class SendablePassThroughResponse extends PassThroughResponse implements SendableResponse
{
    public function send(): void
    {
        $this->__call('send', []);
    }
}
