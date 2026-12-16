<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\FrankenPhp\Integration\Stores\SingleSlotRequestStore;
use RuntimeException;

/**
 * A store whose end() throws, as a destructor that runs when the request's
 * objects are dropped can.
 */
class ThrowingEndStore extends SingleSlotRequestStore
{
    public function end(): void
    {
        $wasActive = $this->isActive();
        parent::end();

        if ($wasActive) {
            throw new RuntimeException('destructor failed during end()');
        }
    }
}
