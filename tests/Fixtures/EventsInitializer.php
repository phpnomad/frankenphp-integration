<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Events\Interfaces\EventStrategy;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;

/**
 * Binds the event strategy first, as phpnomad/core or an event integration
 * does in a real app.
 */
class EventsInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [TestEventStrategy::class => EventStrategy::class];
    }
}
