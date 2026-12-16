<?php

namespace PHPNomad\FrankenPhp\Integration;

use Closure;
use PHPNomad\Di\Interfaces\InstanceProvider;
use PHPNomad\Di\Interfaces\Resetter;
use PHPNomad\Events\Interfaces\EventStrategy;
use PHPNomad\FrankenPhp\Integration\Events\RequestStarted;
use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Interfaces\ServesOneRequest;
use PHPNomad\FrankenPhp\Integration\Loops\FrankenPhpRequestLoop;
use PHPNomad\FrankenPhp\Integration\Loops\SingleRequestLoop;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Logger\Interfaces\LoggerStrategy;
use Throwable;

/**
 * Serves requests from an app that is already booted.
 *
 * The runner boots nothing. The app boots its container once, with
 * FrankenPhpInitializer loaded last, and hands the container to the runner.
 * For each request the runner:
 *
 * 1. fires RequestStarted, which resets every built CanReset object,
 * 2. starts a fresh current Request and Response in the store,
 * 3. calls the app's handler with the current Request and Response,
 * 4. ends the request in the store and collects garbage.
 *
 * In worker mode, a Throwable from one request is written to the error log
 * with its trace, passed to the bound LoggerStrategy and to the optional error
 * callback, and answered with a 500 when no headers went out yet. The worker
 * keeps serving. A Throwable from the cleanup between requests is reported the
 * same way. After the configured number of requests, or once the worker has run
 * for the configured number of seconds, or when the settings' stop check says
 * so, the runner returns after the request in hand, so FrankenPHP starts a
 * fresh worker.
 *
 * Outside FrankenPHP worker mode the runner serves exactly one request. A
 * Throwable is reported, the request is ended, and then the Throwable is
 * rethrown, so PHP handles it as it would in a plain front controller.
 */
class WorkerRunner
{
    protected WorkerSettings $settings;

    protected RequestLoop $loop;

    /**
     * @var Closure(Throwable): void|null
     */
    protected ?Closure $onError = null;

    protected int $handled = 0;

    /**
     * @param InstanceProvider $container The booted container.
     * @param WorkerSettings|null $settings Defaults to WorkerSettings::fromEnvironment().
     * @param RequestLoop|null $loop Defaults to FrankenPHP's loop in worker mode
     *        and a single run otherwise.
     * @param callable(Throwable): void|null $onError Called in worker mode with
     *        each Throwable a request or the cleanup after it throws, after the
     *        runner writes it to the error log and the LoggerStrategy. Use it to
     *        reach an error handler that set_exception_handler() would reach in
     *        classic mode. It is not called in single-request mode, because the
     *        runner rethrows there.
     */
    public function __construct(
        protected InstanceProvider $container,
        ?WorkerSettings $settings = null,
        ?RequestLoop $loop = null,
        ?callable $onError = null
    ) {
        $this->settings = $settings ?? WorkerSettings::fromEnvironment();
        $this->loop = $loop ?? (FrankenPhpRequestLoop::isAvailable()
            ? new FrankenPhpRequestLoop()
            : new SingleRequestLoop());
        $this->onError = $onError === null ? null : Closure::fromCallable($onError);
    }

    /**
     * Serves requests until the loop stops or a limit is reached.
     *
     * @param callable(Request, Response): void $handler The app's per-request
     *        code: dispatch, then send the response. It receives the app's
     *        own Request and Response for this request.
     * @return int How many requests this call served.
     * @throws WorkerConfigurationException When the checks find wiring that
     *         would let requests share state.
     * @throws Throwable In single-request mode, the Throwable the request threw.
     */
    public function run(callable $handler): int
    {
        $this->assertWired();

        /** @var CurrentRequestStore $store */
        $store = $this->container->get(CurrentRequestStore::class);
        /** @var EventStrategy $events */
        $events = $this->container->get(EventStrategy::class);
        $logger = $this->findLogger();

        $this->handled = 0;
        $maxRequests = $this->settings->getMaxRequests();
        $maxAge = $this->settings->getMaxAgeSeconds();
        $shouldStop = $this->settings->getShouldStop();
        $startedAt = $this->now();
        $handleOne = function () use ($handler, $store, $events, $logger): void {
            $this->handleOne($handler, $store, $events, $logger);
        };

        while ($maxRequests === 0 || $this->handled < $maxRequests) {
            $keepRunning = $this->loop->next($handleOne);

            try {
                $this->collectGarbage();
            } catch (Throwable $e) {
                $this->reportFailure($e, $logger, 'cleanup after a request failed');
            }

            if (!$keepRunning) {
                break;
            }

            // The request in hand is done. Stop here if the worker is too old
            // or the app asks for a fresh one.
            if ($maxAge > 0 && $this->now() - $startedAt >= $maxAge) {
                break;
            }

            if ($shouldStop !== null && $this->askShouldStop($shouldStop, $logger)) {
                break;
            }
        }

        return $this->handled;
    }

    /**
     * The current time in seconds. Tests override this to control the clock.
     */
    protected function now(): float
    {
        return microtime(true);
    }

    /**
     * Asks the app's stop check. A check that throws is reported and counts as
     * "keep running", so a broken check never takes the worker down.
     *
     * @param Closure(): bool $shouldStop
     */
    protected function askShouldStop(Closure $shouldStop, ?LoggerStrategy $logger): bool
    {
        try {
            return $shouldStop() === true;
        } catch (Throwable $e) {
            $this->reportFailure($e, $logger, 'the stop check failed');

            return false;
        }
    }

    /**
     * Collects reference cycles between requests. Destructors run here, and
     * a destructor can throw, so the caller catches.
     *
     * @throws Throwable
     */
    protected function collectGarbage(): void
    {
        gc_collect_cycles();
    }

    /**
     * Returns true when the loop serves one request per process, so a
     * failed request's Throwable goes back to PHP.
     */
    protected function servesOneRequest(): bool
    {
        return $this->loop instanceof ServesOneRequest;
    }

    /**
     * @param callable(Request, Response): void $handler
     * @throws Throwable In single-request mode, the Throwable the request threw.
     */
    protected function handleOne(
        callable $handler,
        CurrentRequestStore $store,
        EventStrategy $events,
        ?LoggerStrategy $logger
    ): void {
        $this->handled++;
        $failure = null;

        try {
            // Reset first, so the factories in begin() never see the previous
            // request's state in a CanReset object.
            $events->broadcast(new RequestStarted());
            $store->begin();
            $handler($store->getRequest(), $store->getResponse());
        } catch (Throwable $e) {
            $failure = $e;
            $this->reportFailure($e, $logger, 'request failed');

            if (!$this->servesOneRequest() && !headers_sent()) {
                http_response_code(500);
            }
        }

        try {
            $store->end();
        } catch (Throwable $e) {
            $this->reportFailure($e, $logger, 'cleanup after a request failed');
        }

        if ($failure !== null && $this->servesOneRequest()) {
            throw $failure;
        }
    }

    /**
     * Checks the wiring that the runner can see before it serves:
     *
     * - every type FrankenPhpInitializer bound resolves to the pass-through
     *   class now,
     * - every app interface that the factory's concrete objects implement and
     *   that extends PHPNomad's Request or Response resolves to the
     *   pass-through too,
     * - each factory builds a new object on each call,
     * - a Resetter is bound.
     *
     * It cannot see objects that were built before FrankenPhpInitializer
     * loaded, such as a REST strategy the loader built at boot, or classes
     * that inject the concrete Request or Response class. The container has
     * no public way to list the objects it has built.
     *
     * @throws WorkerConfigurationException
     */
    protected function assertWired(): void
    {
        $bindings = $this->findBindings();

        $this->assertResolvesTo($bindings->getResponseAbstracts(), $bindings->getResponseClass());
        $this->assertResolvesTo($bindings->getRequestAbstracts(), $bindings->getRequestClass());
        $this->assertFactoryBuildsNewObjects($bindings);

        try {
            $this->container->get(Resetter::class);
        } catch (Throwable $e) {
            throw new WorkerConfigurationException(
                'No PHPNomad\Di\Interfaces\Resetter is bound. Use a container that implements Resetter, '
                . 'such as phpnomad/di-container, or bind one before FrankenPhpInitializer loads.',
                0,
                $e
            );
        }
    }

    protected function findBindings(): PassThroughBindings
    {
        try {
            return $this->container->get(PassThroughBindings::class);
        } catch (Throwable $e) {
            return new PassThroughBindings();
        }
    }

    /**
     * @param list<class-string> $abstracts
     * @param class-string $expected
     * @throws WorkerConfigurationException
     */
    protected function assertResolvesTo(array $abstracts, string $expected): void
    {
        foreach ($abstracts as $abstract) {
            try {
                $bound = $this->container->get($abstract);
            } catch (Throwable $e) {
                throw new WorkerConfigurationException(
                    sprintf('%s does not resolve. Load FrankenPhpInitializer in the same container.', $abstract),
                    0,
                    $e
                );
            }

            if (!$bound instanceof $expected) {
                throw new WorkerConfigurationException(sprintf(
                    '%s resolves to %s, not %s, so every request would share one %s. '
                    . 'Load FrankenPhpInitializer after every other initializer, and make sure no later '
                    . 'initializer binds %s again.',
                    $abstract,
                    get_class($bound),
                    $expected,
                    get_class($bound),
                    $abstract
                ));
            }
        }
    }

    /**
     * Builds each concrete twice through the app's factory. Fails when the
     * factory returns one shared object, or when the container resolves an
     * app interface of the concrete to anything but the pass-through object.
     *
     * @throws WorkerConfigurationException
     */
    protected function assertFactoryBuildsNewObjects(PassThroughBindings $bindings): void
    {
        try {
            $factory = $this->container->get(RequestResponseFactory::class);
        } catch (Throwable $e) {
            throw new WorkerConfigurationException(
                'No RequestResponseFactory is bound. Load FrankenPhpInitializer in the same container.',
                0,
                $e
            );
        }

        $pairs = [
            'request' => [
                fn(): object => $factory->createRequest(),
                Request::class,
                $bindings->getRequestAbstracts(),
                $bindings->getRequestClass(),
            ],
            'response' => [
                fn(): object => $factory->createResponse(),
                Response::class,
                $bindings->getResponseAbstracts(),
                $bindings->getResponseClass(),
            ],
        ];

        foreach ($pairs as $name => [$create, $base, $bound, $passThrough]) {
            $first = $create();
            $second = $create();

            if ($first === $second) {
                throw new WorkerConfigurationException(sprintf(
                    'The %s factory returned the same %s object twice, so every request would share it. '
                    . 'The factory must construct a new object on each call and must not resolve it from '
                    . 'the container.',
                    $name,
                    get_class($first)
                ));
            }

            foreach (class_implements($first) as $interface) {
                if ($interface === $base || in_array($interface, $bound, true) || !is_subclass_of($interface, $base)) {
                    continue;
                }

                try {
                    $resolved = $this->container->get($interface);
                } catch (Throwable $e) {
                    // Nothing is bound for this interface, so nothing can share it.
                    continue;
                }

                if (!$resolved instanceof $passThrough) {
                    throw new WorkerConfigurationException(sprintf(
                        '%s resolves to %s, so every class that injects it would share one object across '
                        . 'requests. Pass %s to FrankenPhpInitializer as an extra %s abstract, with a '
                        . 'pass-through subclass that implements it.',
                        $interface,
                        get_class($resolved),
                        $interface,
                        $name
                    ));
                }
            }
        }
    }

    protected function findLogger(): ?LoggerStrategy
    {
        try {
            return $this->container->get(LoggerStrategy::class);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Writes the Throwable with its trace to the error log, then passes it to
     * the LoggerStrategy and, in worker mode, to the error callback. The error
     * log always gets it, because the package cannot tell whether the bound
     * logger writes anywhere.
     */
    protected function reportFailure(Throwable $e, ?LoggerStrategy $logger, string $what): void
    {
        $prefix = $this->servesOneRequest() ? 'PHPNomad ' . $what : 'FrankenPHP worker ' . $what;

        error_log($prefix . ': ' . (string) $e);

        if ($logger !== null) {
            try {
                $logger->critical(
                    sprintf('%s: %s: %s', $prefix, get_class($e), $e->getMessage()),
                    ['exception' => $e]
                );
            } catch (Throwable $loggerFailure) {
                error_log($prefix . ': the LoggerStrategy failed too: ' . (string) $loggerFailure);
            }
        }

        if ($this->onError !== null && !$this->servesOneRequest()) {
            try {
                ($this->onError)($e);
            } catch (Throwable $callbackFailure) {
                error_log($prefix . ': the error callback failed too: ' . (string) $callbackFailure);
            }
        }
    }
}
