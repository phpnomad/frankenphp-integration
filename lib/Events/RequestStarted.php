<?php

namespace PHPNomad\FrankenPhp\Integration\Events;

use PHPNomad\Events\Interfaces\Event;

/**
 * Fired by WorkerRunner at the start of each request, before the new Request
 * and Response are built and before the app's handler runs.
 *
 * This event belongs to the platform layer. FrankenPhpInitializer listens to
 * it to reset the container's resettable objects. The reset comes first so
 * that the app's request factories never read the previous request's state.
 * App code should implement PHPNomad\Di\Interfaces\CanReset instead of
 * listening here.
 */
class RequestStarted implements Event
{
    public static function getId(): string
    {
        return 'frankenphp_request_started';
    }
}
