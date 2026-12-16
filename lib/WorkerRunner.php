<?php

namespace PHPNomad\FrankenPhp\Integration;

use PHPNomad\Di\Interfaces\InstanceProvider;
use PHPNomad\Di\Interfaces\Resetter;
use PHPNomad\Events\Interfaces\EventStrategy;
use PHPNomad\FrankenPhp\Integration\Events\RequestStarted;
use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;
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
 * 1. starts a fresh current Request and Response in the store,
 * 2. fires RequestStarted, which resets every built CanReset object,
 * 3. calls the app's handler with the current Request and Response,
 * 4. ends the request in the store and collects garbage.
 *
 * A Throwable from one request is logged and answered with a 500 when no
 * headers went out yet. The worker keeps serving. After the configured number
 * of requests the runner returns, so FrankenPHP starts a fresh worker.
 *
 * Outside FrankenPHP worker mode the runner serves exactly one request, so the
 * same entry file works under php-fpm and classic FrankenPHP.
 */
class WorkerRunner
{
    protected WorkerSettings $settings;

    protected RequestLoop $loop;

    protected int $handled = 0;

    public function __construct(
        protected InstanceProvider $container,
        ?WorkerSettings $settings = null,
        ?RequestLoop $loop = null
    ) {
        $this->settings = $settings ?? WorkerSettings::fromEnvironment();
        $this->loop = $loop ?? (FrankenPhpRequestLoop::isAvailable()
            ? new FrankenPhpRequestLoop()
            : new SingleRequestLoop());
    }

    /**
     * Serves requests until the loop stops or the request limit is reached.
     *
     * @param callable(Request, Response): void $handler The app's per-request
     *        code: dispatch, then send the response. It receives the app's
     *        own Request and Response for this request.
     * @return int How many requests this call served.
     * @throws WorkerConfigurationException When the app is wired so that
     *         requests could share state.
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
        $handleOne = function () use ($handler, $store, $events, $logger): void {
            $this->handleOne($handler, $store, $events, $logger);
        };

        while ($maxRequests === 0 || $this->handled < $maxRequests) {
            $keepRunning = $this->loop->next($handleOne);
            gc_collect_cycles();

            if (!$keepRunning) {
                break;
            }
        }

        return $this->handled;
    }

    /**
     * @param callable(Request, Response): void $handler
     */
    protected function handleOne(
        callable $handler,
        CurrentRequestStore $store,
        EventStrategy $events,
        ?LoggerStrategy $logger
    ): void {
        $this->handled++;

        try {
            $store->begin();
            $events->broadcast(new RequestStarted());
            $handler($store->getRequest(), $store->getResponse());
        } catch (Throwable $e) {
            $this->report($e, $logger);

            if (!headers_sent()) {
                http_response_code(500);
            }
        } finally {
            $store->end();
        }
    }

    /**
     * Checks that the pass-through classes won the Request and Response
     * bindings and that a Resetter is bound. Without these, a worker would
     * leak one request's state into the next, so it is better not to start.
     *
     * @throws WorkerConfigurationException
     */
    protected function assertWired(): void
    {
        $checks = [
            Response::class => PassThroughResponse::class,
            Request::class => PassThroughRequest::class,
        ];

        foreach ($checks as $abstract => $expected) {
            $bound = $this->container->get($abstract);

            if (!$bound instanceof $expected) {
                throw new WorkerConfigurationException(sprintf(
                    '%s resolves to %s, not %s. Load FrankenPhpInitializer after every other initializer, '
                    . 'and make sure nothing resolves %s before it loads.',
                    $abstract,
                    get_class($bound),
                    $expected,
                    $abstract
                ));
            }
        }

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

    protected function findLogger(): ?LoggerStrategy
    {
        try {
            return $this->container->get(LoggerStrategy::class);
        } catch (Throwable $e) {
            return null;
        }
    }

    protected function report(Throwable $e, ?LoggerStrategy $logger): void
    {
        $message = sprintf(
            'FrankenPHP worker request failed: %s: %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );

        if ($logger !== null) {
            try {
                $logger->critical($message, ['exception' => $e]);

                return;
            } catch (Throwable $loggerFailure) {
                // Fall through to error_log so the failure is not lost.
            }
        }

        error_log($message);
    }
}
