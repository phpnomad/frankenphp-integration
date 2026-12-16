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

1. It fires the package's `RequestStarted` event. The package's listener calls `Resetter::reset()`, which resets every built object that implements `CanReset`. The reset comes first, so your request factories never read the previous request's state.
2. It starts a new current Request and Response. It builds them with the two callables you gave `FrankenPhpInitializer`.
3. It calls your handler with your app's own Request and Response for this request.
4. It ends the request, drops the current pair, and runs `gc_collect_cycles()`.

### Errors

The runner always writes a failed request's exception to the PHP error log with its full stack trace. It also passes the exception to the bound `LoggerStrategy`, if there is one. The error log always gets the entry, because a bound logger does not always write anywhere. phpnomad/core's `Logger`, for example, only broadcasts an `ItemLogged` event.

What happens next depends on the mode.

- **Worker mode.** The runner sends a bare 500 when no headers went out yet, calls your error callback if you gave one, and serves the next request. `set_exception_handler()` does not fire in worker mode until the worker script ends. To reach the same handler, pass it as the fourth argument: `new WorkerRunner($container, null, null, fn(Throwable $e) => $reporter->report($e))`.
- **Single-request mode** (php-fpm, classic FrankenPHP, the CLI). The runner ends the request and then rethrows the exception. PHP handles it as it does for a plain front controller: it logs it, calls the handler set with `set_exception_handler()`, sends the 500, and sets the exit status. The error log then holds two entries for the failure, the runner's and PHP's.

An exception from a destructor between requests, during `gc_collect_cycles()` or when the request's objects are dropped, is reported the same way. The worker keeps serving.

### Start-up checks

Before the first request, the runner checks the wiring it can see. It refuses to start in these cases:

- `Request`, `Response`, or an extra type you passed to `FrankenPhpInitializer` resolves to something other than the pass-through object. A later initializer that binds one of them again causes this.
- Your concrete Request or Response implements an app interface that extends PHPNomad's `Request` or `Response`, the container resolves that interface, and you did not pass it as an extra type.
- A factory callable returns the same object on two calls. The runner calls each factory twice to find out.
- No `Resetter` is bound.

The checks prove only that these types resolve to the pass-through objects now. They cannot see objects that the container built before `FrankenPhpInitializer` loaded, or classes that inject your concrete Request or Response class. The rules below cover those cases.

### Rules for worker mode

Follow these three rules. If you break one, the worker shares one object across requests, and the start-up checks cannot always see it.

1. **Nothing may resolve `Request`, `Response`, or a service that injects them while the app boots.** An object built before `FrankenPhpInitializer` loads keeps your app's own Response for the life of the worker. The most common case is a REST strategy or a middleware. PHPNomad's loader builds the REST strategy during boot, when it registers an initializer's controllers, and an earlier initializer's `load()` method can build middleware. So any strategy or middleware that the loader builds at boot must not keep `Request` or `Response` from its constructor. Resolve them from the container when it dispatches, or take them as method arguments. A strategy that broke this rule in a real service sent the headers of one request's 404, 405 and error responses with later requests. The runner cannot detect this, because a PHPNomad container has no public way to list the objects it has built.
2. **Pass every app interface that your concrete Request or Response is bound under as an extra type.** If your app binds `AppResponse` to both `Response` and `SendableResponse`, pass `SendableResponse` to `FrankenPhpInitializer`, with a pass-through subclass that implements it. The runner detects this case when the interface extends PHPNomad's `Request` or `Response`.
3. **No class may inject your concrete Request or Response class.** The container builds one instance of the concrete class and gives it to every class that asks, across all requests. Type the dependency against the interface. The runner cannot detect this.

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

The package does not know your concrete classes. You give `FrankenPhpInitializer` two callables. The first builds your Request for the request that just started. The second builds an empty Response.

Each callable must construct a new object on every call, for example `fn() => new Response()`. Never resolve the object from the container, as in `fn() => $container->get(AppResponse::class)`. The container returns the same object every time, so every request would share it. The store refuses an object that is the same as the previous request's, and the start-up check refuses a factory that returns one object twice.

FrankenPHP refreshes `$_SERVER`, `$_GET`, `$_POST` and `php://input` for each request in worker mode, so a `fromGlobals()` constructor works.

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

Code that types against your concrete Response class cannot receive the pass-through object. The container builds one instance of the concrete class instead and shares it across every request. Type such code against the interface.

## Classic mode, php-fpm and WordPress

When the entry file runs outside FrankenPHP worker mode, `WorkerRunner` serves exactly one request and returns. The same file works under php-fpm and classic FrankenPHP. The pass-through objects forward to the one Request and Response of that request. An uncaught exception reaches PHP as it does without the package, so the error log, `set_exception_handler()`, the 500 status and the exit status behave as before. The runner also writes its own error log entry and calls the bound `LoggerStrategy` first.

Code that runs outside the runner, such as a CLI command, can still use the pass-through objects. The store starts a request the first time something reads it.

WordPress plugins do not load this package. Nothing changes for them.

## Restart after a set number of requests or seconds

A worker stops after it serves `MAX_REQUESTS` requests. FrankenPHP then starts a fresh worker in its place. This limits slow memory growth. The runner reads `MAX_REQUESTS` from the server variables, which the Caddyfile `env` line sets, or from the process environment. The default is 500. Set `0` for no limit.

A worker can also stop when it gets old. Set `WORKER_MAX_AGE` to a number of seconds. The runner counts from the moment `run()` starts. After each request, it compares the worker's age with the limit and stops once the age reaches it. The default is `0`, which means no age limit. A value that is not a whole number of 0 or more counts as `0`.

```caddyfile
worker {
	file /app/public/worker.php
	num 8
	match *
	env MAX_REQUESTS 500
	env WORKER_MAX_AGE 300
}
```

Set `WORKER_MAX_AGE` when your service reads config or secrets at boot and needs to pick up a change. A rotated signing secret is the common case. A worker keeps the value it read when it booted, so without an age limit it keeps the old secret until it reaches `MAX_REQUESTS`. With a limit of 300, a worker serves its last request once it is five minutes old, and the worker that replaces it boots with the new secret.

The runner never interrupts a request. It checks the age after a request ends. This means an idle worker cannot stop on its own, because it is blocked while it waits for the next request. A worker that passes its age limit while idle serves one more request and then stops. On a quiet service, the old config can answer that last request.

When you set both limits, the first one a worker reaches ends it. A busy worker usually reaches `MAX_REQUESTS` first. A quiet worker usually reaches `WORKER_MAX_AGE` first.

To set the values in code, pass `new WorkerSettings(1000, 300)` as the second argument to `WorkerRunner`. The first number is the request limit and the second is the age limit in seconds.

### Stop on a check of your own

Some apps need a different signal than age, such as a config file that changed on disk. Pass a callable as the third argument to `WorkerSettings`. The runner calls it after each request. When it returns `true`, the worker stops after that request.

```php
$bootTime = filemtime('/app/config/fleet.json');

$settings = new WorkerSettings(500, 300, function () use ($bootTime): bool {
	clearstatcache(true, '/app/config/fleet.json');

	return filemtime('/app/config/fleet.json') !== $bootTime;
});

(new WorkerRunner($container, $settings))->run($handler);
```

The check runs once per request, so keep it cheap. If it throws, the runner writes the error to the log, calls the error callback, and keeps the worker running. The same limit applies as for the age check. An idle worker serves one more request before it sees the change.

Set the thread count and the limits from the service's measured memory. Each worker thread boots its own copy of the app.

## Public API

| Class | What it does |
| --- | --- |
| `FrankenPhpInitializer` | Binds the store, the pass-through Request and Response, the factory, and the container as `Resetter`. Registers the reset listener. Load it last. |
| `WorkerRunner` | Runs the request loop around your handler. Takes the booted container, optional `WorkerSettings`, an optional `RequestLoop`, and an optional error callback for worker mode. |
| `WorkerSettings` | Holds the request limit, the age limit in seconds, and an optional stop check. `WorkerSettings::fromEnvironment()` reads `MAX_REQUESTS` and `WORKER_MAX_AGE`. |
| `Http\PassThroughRequest` | Implements `Request` and forwards each call to the current Request. |
| `Http\PassThroughResponse` | Implements `Response` and forwards each call to the current Response. A clone is an independent copy. |
| `Interfaces\CurrentRequestStore` | Holds the current Request and Response. `Stores\SingleSlotRequestStore` keeps one pair per thread. |
| `Interfaces\RequestResponseFactory` | Builds the app's Request and Response. `Factories\CallbackRequestResponseFactory` wraps two callables. |
| `Interfaces\RequestLoop` | Waits for the next request. `Loops\FrankenPhpRequestLoop` wraps `frankenphp_handle_request()`, and `Loops\SingleRequestLoop` runs once. |
| `Interfaces\ServesOneRequest` | Marks a loop that serves one request per process. The runner rethrows a failed request's exception for such a loop. `SingleRequestLoop` implements it. |
| `PassThroughBindings` | Lists every type `FrankenPhpInitializer` bound to the pass-through classes, so the runner can check each one. |
| `Events\RequestStarted` | Fired at the start of each request, before the new Request and Response are built. Its listener, `Listeners\ResetOnRequestStart`, calls `Resetter::reset()`. App code implements `CanReset` and does not listen here. |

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
