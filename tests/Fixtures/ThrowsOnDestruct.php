<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use RuntimeException;

/**
 * Sits in a reference cycle, so only gc_collect_cycles() destroys it, and its
 * destructor throws.
 */
class ThrowsOnDestruct
{
    public ?self $self = null;

    public static function makeCycle(): void
    {
        $object = new self();
        $object->self = $object;
    }

    public function __destruct()
    {
        throw new RuntimeException('destructor failed during gc');
    }
}
