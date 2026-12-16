<?php

namespace PHPNomad\FrankenPhp\Integration\Interfaces;

/**
 * Marks a RequestLoop that serves exactly one request per process, as
 * php-fpm, classic FrankenPHP and the CLI do.
 *
 * WorkerRunner rethrows a request's Throwable when its loop implements this
 * interface. PHP's own uncaught-exception path then runs as it does for a
 * plain front controller: the error log entry with its trace, any handler set
 * with set_exception_handler(), the 500 status and exit status 255.
 */
interface ServesOneRequest
{
}
