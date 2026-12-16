<?php

namespace PHPNomad\FrankenPhp\Integration\Listeners;

use PHPNomad\Di\Interfaces\Resetter;
use PHPNomad\Events\Interfaces\CanHandle;
use PHPNomad\Events\Interfaces\Event;

/**
 * Resets every built object that implements CanReset when a request starts.
 *
 * @implements CanHandle<\PHPNomad\FrankenPhp\Integration\Events\RequestStarted>
 */
class ResetOnRequestStart implements CanHandle
{
    public function __construct(protected Resetter $resetter)
    {
    }

    public function handle(Event $event): void
    {
        $this->resetter->reset();
    }
}
