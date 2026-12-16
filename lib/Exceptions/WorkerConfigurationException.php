<?php

namespace PHPNomad\FrankenPhp\Integration\Exceptions;

use LogicException;

/**
 * Thrown at worker start, or while the initializer loads, when the app is
 * wired in a way that would let one request's state reach another.
 */
class WorkerConfigurationException extends LogicException
{
}
