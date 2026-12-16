<?php
// Runs the runner once under the CLI, the way php-fpm or classic FrankenPHP
// would, with a handler that throws. Argument: "handler" sets an exception
// handler first, "plain" does not.

require __DIR__ . '/../../../vendor/autoload.php';

use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestApp;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;

ini_set('log_errors', '1');
ini_set('display_errors', '0');
ini_set('error_log', $argv[2]);

if (($argv[1] ?? '') === 'handler') {
    set_exception_handler(function (Throwable $e): void {
        echo 'handled: ' . $e->getMessage();
    });
}

(new WorkerRunner(TestApp::boot(false)))->run(function (): void {
    throw new RuntimeException('classic boom');
});

echo 'not reached';
