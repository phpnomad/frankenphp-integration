<?php
/**
 * public/worker.php: the one front controller for a PHPNomad service.
 *
 * In FrankenPHP worker mode this file runs once per worker thread. It boots
 * the app, then serves requests until MAX_REQUESTS is reached. Under php-fpm
 * or classic FrankenPHP the same file serves exactly one request.
 *
 * Replace the App\ classes with your service's own.
 */

require __DIR__ . '/../vendor/autoload.php';

use App\AppInitializer;
use App\Http\Request;        // the app's own concrete Request
use App\Http\Response;       // the app's own concrete Response
use App\Rest\RestStrategy;   // the app's REST strategy, with a dispatch() method
use App\Rest\RateLimitMiddleware;
use PHPNomad\Core\Bootstrap\CoreInitializer;
use PHPNomad\Di\Container\Container;
use PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\Http\Interfaces\Request as RequestInterface;
use PHPNomad\Http\Interfaces\Response as ResponseInterface;
use PHPNomad\Loader\Bootstrapper;

// 1. Boot once.
$container = new Container();

(new Bootstrapper(
    $container,
    new CoreInitializer(),
    new AppInitializer(),
    // The platform loads last, so its Request and Response bindings win.
    new FrankenPhpInitializer(
        fn() => Request::fromGlobals(),
        fn() => new Response()
    )
))->load();

// 2. Do one-time setup here, never inside the handler. Anything added inside
//    the handler is added again on every request.
$rest = $container->get(RestStrategy::class);
$rest->addGlobalMiddleware('/', $container->get(RateLimitMiddleware::class));

// 3. Serve. The handler gets the app's own Request and Response for this
//    request. Dispatch, add per-request headers, and send.
(new WorkerRunner($container))->run(
    function (RequestInterface $request, ResponseInterface $response) use ($rest): void {
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $response->setStatus(204);
            $response->send();

            return;
        }

        $result = $rest->dispatch();
        $result->setHeader('X-Content-Type-Options', 'nosniff');
        $result->setHeader('X-Frame-Options', 'DENY');
        $result->send();
    }
);
