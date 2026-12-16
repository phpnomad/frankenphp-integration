# phpnomad/frankenphp-integration

[![Latest Version](https://img.shields.io/packagist/v/phpnomad/frankenphp-integration.svg)](https://packagist.org/packages/phpnomad/frankenphp-integration) [![Total Downloads](https://img.shields.io/packagist/dt/phpnomad/frankenphp-integration.svg)](https://packagist.org/packages/phpnomad/frankenphp-integration) [![PHP Version](https://img.shields.io/packagist/php-v/phpnomad/frankenphp-integration.svg)](https://packagist.org/packages/phpnomad/frankenphp-integration) [![License](https://img.shields.io/packagist/l/phpnomad/frankenphp-integration.svg)](https://packagist.org/packages/phpnomad/frankenphp-integration)

Runs a [PHPNomad](https://phpnomad.com) app in [FrankenPHP](https://frankenphp.dev) worker mode. The app boots once per worker thread and then serves many requests, and each request still sees its own Request and Response. Controllers, services and the PHPNomad interfaces stay as they are. The same entry file also serves classic FrankenPHP and php-fpm.

## What worker mode is

In classic mode, PHP starts every request from nothing. It loads the app, runs every initializer, builds every object the request needs, and then throws it all away. In [worker mode](https://frankenphp.dev/docs/worker/), FrankenPHP runs a worker script once per thread. The script boots the app and then waits in a loop. Each pass through the loop handles one request. The boot cost goes away, so a request does only its own work.

## Why PHPNomad needs this package

PHPNomad's container builds each object once and keeps it for the life of the process. In classic mode the process lives for one request, so that is safe. In worker mode the process lives for hundreds of requests, and two things go wrong.

- **Captured Response.** A controller that injects `Response` keeps the object it got when the container built it. Every later request writes into that same object, so headers, status and body from one request reach the next. In a test of a production PHPNomad service in worker mode with no fix, 1,471 of 2,000 mixed requests came back with another request's headers.
- **Per-request state in long-lived objects.** A holder that remembers the current tenant, user or scope keeps that value into the next request unless something clears it.

This package fixes both from the platform layer. It binds its own `Request` and `Response` that pass every call to the objects for the request in progress, and it resets every container object that opts in before each request starts.

## Installation

```bash
composer require phpnomad/frankenphp-integration
```

The package needs PHP 8.2 or later and `phpnomad/di` 2.1 or later. To reset objects between requests, the container must implement `PHPNomad\Di\Interfaces\Resetter`. `phpnomad/di-container` 1.2 and later does.

## The worker entry file

A service has one front controller. In worker mode, FrankenPHP runs it once per thread. Write it in three parts: boot, one-time setup, and the per-request handler.

```php
<?php
// public/worker.php

require __DIR__ . '/../vendor/autoload.php';

use App\AppInitializer;
use App\Http\Request;        // your app's concrete Request
use App\Http\Response;       // your app's concrete Response
use App\Rest\RestStrategy;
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
    // Load the platform last, so its Request and Response bindings win.
    new FrankenPhpInitializer(
        fn() => Request::fromGlobals(),
        fn() => new Response()
    )
))->load();

// 2. One-time setup. Never add middleware or listeners inside the handler,
//    because the handler runs on every request.
$rest = $container->get(RestStrategy::class);

// 3. Serve.
(new WorkerRunner($container))->run(
    function (RequestInterface $request, ResponseInterface $response) use ($rest): void {
        $result = $rest->dispatch();
        $result->setHeader('X-Frame-Options', 'DENY');
        $result->send();
    }
);
```

The [examples folder](examples/) has a fuller entry file, a Caddyfile, a `php.ini` and a Dockerfile.

To move an existing front controller to this shape, do these steps:

1. Move the app boot to the top of the file, above the runner.
2. Move all work that must happen once, such as `addGlobalMiddleware()`, out of the request path and into the one-time setup.
3. Move all per-request work, such as CORS headers, into the handler.
4. Remove `exit` calls and raw `header()` calls from the request path. Set headers on the Response instead. An `exit` in worker mode stops the worker.
5. Start the server and send several requests. Each response must carry only its own headers.

### How the runner handles a request

For each request, `WorkerRunner` does these steps in order:

1. It starts a new current Request and Response. It builds them with the two callables you gave `FrankenPhpInitializer`.
2. It fires the package's `RequestStarted` event. The package's listener calls `Resetter::reset()`, which resets every built object that implements `CanReset`.
3. It calls your handler with your app's own Request and Response for this request.
4. It ends the request, drops the current pair, and runs `gc_collect_cycles()`.

If the handler throws, the runner logs the error through the bound `LoggerStrategy` (or `error_log()` when none is bound). It sends a bare 500 when no headers went out yet, and then it serves the next request.

Before the first request, the runner checks the wiring. It refuses to start if `Request` or `Response` resolves to something other than the pass-through classes, or if no `Resetter` is bound. Either problem would let one request's state reach another.

## Make a holder resettable with CanReset

An object that keeps per-request data in its properties implements `PHPNomad\Di\Interfaces\CanReset`. The container calls `reset()` on it before each request in worker mode.

```php
use PHPNomad\Di\Interfaces\CanReset;

class TenantContextProvider implements CanReset
{
    private ?int $orgId = null;

    public function setOrgId(int $orgId): void
    {
        $this->orgId = $orgId;
    }

    public function getOrgId(): ?int
    {
        return $this->orgId;
    }

    public function reset(): void
    {
        $this->orgId = null;
    }
}
```

Keep configuration and injected services in `reset()`. Clear only what belongs to one request. The container resets only objects it has already built, and it never builds an object just to reset it.

A static property cannot be reset this way. Move static per-request state into an object that the container manages, and then make that object resettable.

## Your app's Request and Response

The package does not know your concrete classes. You give `FrankenPhpInitializer` two callables. The first builds your Request for the request that just started. The second builds an empty Response. FrankenPHP refreshes `$_SERVER`, `$_GET`, `$_POST` and `php://input` for each request in worker mode, so a `fromGlobals()` constructor works.

The package binds `PassThroughRequest` to `PHPNomad\Http\Interfaces\Request` and `PassThroughResponse` to `PHPNomad\Http\Interfaces\Response`. Every class that injects those interfaces gets the pass-through object, and each call on it reaches the object for the request in progress.

- **Extra methods.** Calls to public methods that your class has beyond the interface, such as `send()` or `setUser()`, go to the current object through `__call()`.
- **Clones.** `clone $response` returns an independent copy. The copy starts from the current Response and then keeps its own state, as a clone does in classic mode. Code such as `GetByIdController` in `phpnomad/framework` works unchanged. The copy is only as deep as your class's own clone, so a Response that wraps another object needs its own `__clone()`.
- **Extra types.** To bind the pass-through objects to more types, pass them as the third and fourth arguments. Each type must be an interface or class that the pass-through object is. For an app interface that extends PHPNomad's `Response`, extend `PassThroughResponse`, implement your interface, and pass your subclass as the sixth argument.

```php
new FrankenPhpInitializer(
    fn() => Request::fromGlobals(),
    fn() => new Response(),
    [],
    [SendableResponse::class],
    PassThroughRequest::class,
    SendablePassThroughResponse::class
);
```

Code that types against your concrete Response class cannot receive the pass-through object. Type it against the interface instead.

## Classic mode, php-fpm and WordPress

When the entry file runs outside FrankenPHP worker mode, `WorkerRunner` serves exactly one request and returns. The same file works under php-fpm and classic FrankenPHP with no change. The pass-through objects still work. They forward to the one Request and Response of that request.

Code that runs outside the runner, such as a CLI command, can still use the pass-through objects. The store starts a request the first time something reads it.

WordPress plugins do not load this package. Nothing changes for them.

## Restart after a set number of requests

A worker stops after it serves `MAX_REQUESTS` requests. FrankenPHP then starts a fresh worker in its place. This limits slow memory growth. The runner reads `MAX_REQUESTS` from the server variables, which the Caddyfile `env` line sets, or from the process environment. The default is 500. Set `0` for no limit.

```caddyfile
worker {
	file /app/public/worker.php
	num 8
	match *
	env MAX_REQUESTS 500
}
```

To set the value in code, pass `new WorkerSettings(1000)` as the second argument to `WorkerRunner`.

Set the thread count and the request limit from the service's measured memory. Each worker thread boots its own copy of the app.

## Public API

| Class | What it does |
| --- | --- |
| `FrankenPhpInitializer` | Binds the store, the pass-through Request and Response, the factory, and the container as `Resetter`. Registers the reset listener. Load it last. |
| `WorkerRunner` | Runs the request loop around your handler. Takes the booted container, optional `WorkerSettings`, and an optional `RequestLoop`. |
| `WorkerSettings` | Holds the request limit. `WorkerSettings::fromEnvironment()` reads `MAX_REQUESTS`. |
| `Http\PassThroughRequest` | Implements `Request` and forwards each call to the current Request. |
| `Http\PassThroughResponse` | Implements `Response` and forwards each call to the current Response. A clone is an independent copy. |
| `Interfaces\CurrentRequestStore` | Holds the current Request and Response. `Stores\SingleSlotRequestStore` keeps one pair per thread. |
| `Interfaces\RequestResponseFactory` | Builds the app's Request and Response. `Factories\CallbackRequestResponseFactory` wraps two callables. |
| `Interfaces\RequestLoop` | Waits for the next request. `Loops\FrankenPhpRequestLoop` wraps `frankenphp_handle_request()`, and `Loops\SingleRequestLoop` runs once. |
| `Events\RequestStarted` | Fired at the start of each request. Its listener, `Listeners\ResetOnRequestStart`, calls `Resetter::reset()`. App code implements `CanReset` and does not listen here. |

## Known limits

- **One request per thread.** The store keeps one current pair per thread. FrankenPHP runs one request per thread at a time, so this is correct today. A runtime that runs several requests in one thread at once needs a different `CurrentRequestStore`.
- **No WordPress worker mode.** WordPress keeps request state in globals, and FrankenPHP documents it in classic mode only.
- **Static state is not reset.** The reset reaches only objects in the container. Static properties, static variables in functions and globals keep their values across requests.
- **Long-lived connections.** A database connection opened at boot lives as long as the worker. The integration that owns the connection must check it and reconnect, for example through `CanReset`.
- **Streams hold a thread.** A server-sent event stream keeps its worker thread busy until it closes. Size the thread count for it.

## Development

```bash
composer install
composer test
composer phpstan
```

The smoke test in `tests/Smoke` runs a small PHPNomad app in a real FrankenPHP worker with Docker and checks that no request sees another request's status, headers or body.

```bash
tests/Smoke/run.sh worker 4000    # worker mode, expect 0 failures
tests/Smoke/run.sh classic 600    # the same entry file in classic mode
tests/Smoke/run.sh negative 2000  # app Response bound, no runner: expect failures
```

## License

MIT. See [LICENSE.txt](LICENSE.txt).
