<?php
// Worker entry file for the smoke test. The same file serves classic mode.

require __DIR__ . '/vendor/autoload.php';

use PHPNomad\Di\Container\Container;
use PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Bootstrapper;
use PHPNomad\Symfony\Component\EventDispatcherIntegration\Initializer as EventsInitializer;
use Smoke\AppInitializer;
use Smoke\AppRequest;
use Smoke\AppResponse;
use Smoke\AppResponseOnlyInitializer;
use Smoke\RequestCounter;
use Smoke\Router;

$negative = (bool) getenv('SMOKE_NEGATIVE');

$container = new Container();
$initializers = [
    new EventsInitializer(),
    new AppInitializer(),
    new FrankenPhpInitializer(
        fn() => AppRequest::fromGlobals(),
        fn() => new AppResponse()
    ),
];
if ($negative) {
    $initializers[] = new AppResponseOnlyInitializer();
}
(new Bootstrapper($container, ...$initializers))->load();

$router = new Router($container);
$counter = $container->get(RequestCounter::class);

$handler = function (Request $request, Response $response) use ($router, $counter): void {
    $counter->count++;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($path === '/healthz') {
        echo 'ok';
        return;
    }

    $result = $router->dispatch($request, $response);
    $result->setHeader('X-Frame-Options', 'DENY');
    $result->setHeader('X-Worker-Count', (string) $counter->count);
    $result->send();
};

if (!$negative) {
    (new WorkerRunner($container))->run($handler);
    return;
}

// Negative control: no runner, and the app's own Response bound, as a worker
// without this package would run.
$store = $container->get(CurrentRequestStore::class);
ignore_user_abort(true);
while (frankenphp_handle_request(function () use ($handler, $store, $container) {
    $store->begin();
    try {
        $handler($store->getRequest(), $container->get(Response::class));
    } catch (Throwable $e) {
        http_response_code(500);
    }
    $store->end();
})) {
    gc_collect_cycles();
}
