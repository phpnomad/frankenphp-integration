<?php

namespace PHPNomad\FrankenPhp\Integration\Events;

use PHPNomad\Events\Interfaces\Event;

/**
 * Fired by WorkerRunner at the start of each request, after the fresh Request
 * and Response are in place and before the app's handler runs.
 *
 * This event belongs to the platform layer. FrankenPhpInitializer listens to
 * it to reset the container's resettable objects. App code should implement
 * PHPNomad\Di\Interfaces\CanReset instead of listening here.
 */
class RequestStarted implements Event
{
    public static function getId(): string
    {
        return 'frankenphp_request_started';
    }
}
