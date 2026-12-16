<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\Di\Interfaces\InstanceProvider;
use PHPNomad\Events\Interfaces\EventStrategy;
use PHPNomad\FrankenPhp\Integration\Events\RequestStarted;
use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Loops\SingleRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppRequest;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\CloningController;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EchoController;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\RequestScopedHolder;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ScriptedRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestApp;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestContainer;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestEventStrategy;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestLogger;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Logger\Interfaces\LoggerStrategy;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class WorkerRunnerTest extends TestCase
{
    private string $log = '';

    private string|false $previousLog = false;

    protected function setUp(): void
    {
        AppResponse::$sent = [];
        $this->log = (string) tempnam(sys_get_temp_dir(), 'fpi');
        $this->previousLog = ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
        @unlink($this->log);
        $_GET = [];
        unset($_SERVER['HTTP_ORIGIN'], $_SERVER['MAX_REQUESTS']);
    }

    /**
     * The app's per-request handler: route by path, dispatch to a container
     * cached controller, add one per-request header, send.
     */
    private function handler(InstanceProvider $container): callable
    {
        return function (Request $request, Response $response) use ($container): void {
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
            $path = parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);

            if ($path === '/items') {
                $id = $request->getParam('id');
                $result = $container->get(CloningController::class)->handle(is_string($id) ? $id : '');
            } else {
                $result = $container->get(EchoController::class)->handle();
            }

            $result->setHeader('X-Frame-Options', 'DENY');
            $result->send();
        };
    }

    /**
     * @return list<array{server?: array<string, string>, get?: array<string, string>}>
     */
    private function mixedRequests(int $count): array
    {
        $kinds = [
            ['get' => ['name' => 'alice']],
            ['get' => ['name' => 'bob'], 'server' => ['HTTP_ORIGIN' => 'https://a.example']],
            ['get' => ['name' => 'missing']],
            ['get' => ['id' => '7'], 'server' => ['REQUEST_URI' => '/items']],
            ['get' => ['name' => 'carol'], 'server' => ['HTTP_ORIGIN' => 'https://b.example']],
        ];

        mt_srand(1234);
        $requests = [];
        for ($i = 0; $i < $count; $i++) {
            $requests[] = $kinds[mt_rand(0, count($kinds) - 1)];
        }

        return $requests;
    }

    public function testResponsesNeverLeakAcrossRequests(): void
    {
        $container = TestApp::boot();
        $requests = $this->mixedRequests(300);
        $runner = new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop($requests));

        $handled = $runner->run($this->handler($container));

        $this->assertSame(300, $handled);
        $this->assertCount(300, AppResponse::$sent);

        foreach ($requests as $i => $request) {
            $sent = AppResponse::$sent[$i];
            $origin = $request['server']['HTTP_ORIGIN'] ?? null;
            $name = $request['get']['name'] ?? null;
            $isItem = ($request['server']['REQUEST_URI'] ?? '/') === '/items';

            $this->assertSame('DENY', $sent['headers']['X-Frame-Options'], "request $i");

            if ($isItem) {
                $this->assertSame(201, $sent['status'], "request $i status");
                $this->assertSame('item 7', $sent['body'], "request $i body");
                $this->assertSame('7', $sent['headers']['X-Id'], "request $i X-Id");
            } elseif ($name === 'missing') {
                $this->assertSame(404, $sent['status'], "request $i status");
                $this->assertSame('{"error":"Not found."}', $sent['body'], "request $i body");
            } else {
                $this->assertSame(200, $sent['status'], "request $i status");
                $this->assertSame('hello ' . $name, $sent['body'], "request $i body");
                $this->assertArrayNotHasKey('Content-Type', $sent['headers'], "request $i Content-Type leak");
            }

            if (!$isItem) {
                $this->assertArrayNotHasKey('X-Id', $sent['headers'], "request $i X-Id leak");
            }

            if ($origin === null) {
                $this->assertArrayNotHasKey('X-Echo-Origin', $sent['headers'], "request $i origin leak");
            } elseif (!$isItem) {
                $this->assertSame($origin, $sent['headers']['X-Echo-Origin'], "request $i origin");
            }
        }

        // The container kept one controller for the whole run, as it does in production.
        $this->assertInstanceOf(PassThroughResponse::class, $container->get(Response::class));
    }

    public function testWithoutThePassThroughResponseStateLeaks(): void
    {
        // Negative control: the app's own Response stays bound, so the cached
        // controller keeps the first Response it got. Requests stay fresh, so
        // only the Response can carry state over.
        $container = TestApp::boot(true, false);
        $container->bind(PassThroughRequest::class, Request::class);
        $store = $container->get(CurrentRequestStore::class);
        $handler = $this->handler($container);
        $loop = new ScriptedRequestLoop([
            ['get' => ['name' => 'missing']],
            ['get' => ['name' => 'b']],
        ]);

        while ($loop->next(function () use ($handler, $container, $store) {
            $store->begin();
            $handler($store->getRequest(), $container->get(Response::class));
            $store->end();
        })) {
        }

        // The second request never set a status or a Content-Type, yet it
        // carries the first request's 404 and JSON header.
        $this->assertSame(404, AppResponse::$sent[1]['status']);
        $this->assertSame('application/json', AppResponse::$sent[1]['headers']['Content-Type'] ?? null);
    }

    public function testResetsTheContainerOncePerRequestBeforeTheHandler(): void
    {
        $container = TestApp::boot();
        $holder = $container->get(RequestScopedHolder::class);
        $seenAtStart = [];

        $runner = new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop($this->mixedRequests(5)));
        $runner->run(function () use ($holder, &$seenAtStart): void {
            $seenAtStart[] = $holder->tenant;
            $holder->tenant = 'tenant-from-this-request';
        });

        $this->assertSame(5, $container->resetCalls);
        $this->assertSame(5, $holder->resets);
        $this->assertSame([null, null, null, null, null], $seenAtStart);

        /** @var TestEventStrategy $events */
        $events = $container->get(EventStrategy::class);
        $this->assertSame(array_fill(0, 5, RequestStarted::class), $events->broadcasts);
    }

    public function testResetsBeforeTheFactoriesBuildTheNextRequest(): void
    {
        // The app builds each Request with the session's user, and its auth
        // step fills the session during the request. Request 2 is bob's and
        // must not be built with alice still in the session.
        $container = new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestContainer();
        $session = $container->get(\PHPNomad\FrankenPhp\Integration\Tests\Fixtures\Session::class);
        (new \PHPNomad\Loader\Bootstrapper(
            $container,
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EventsInitializer(),
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppInitializer(),
            new \PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer(
                fn() => new AppRequest([], $_GET, '', $session->user),
                fn() => new AppResponse()
            )
        ))->load();

        $builtWith = [];
        $loop = new ScriptedRequestLoop([['get' => ['name' => 'alice']], ['get' => ['name' => 'bob']]]);
        (new WorkerRunner($container, new WorkerSettings(0), $loop))->run(
            function (Request $request) use ($session, &$builtWith): void {
                $builtWith[] = [$request->getParam('name'), $request->getUser()];
                $session->user = new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\NamedUser((string) $request->getParam('name'));
            }
        );

        $this->assertSame([['alice', null], ['bob', null]], $builtWith);
    }

    public function testFiresTheResetBeforeBuildingTheRequest(): void
    {
        $order = [];
        $container = new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestContainer();
        (new \PHPNomad\Loader\Bootstrapper(
            $container,
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EventsInitializer(),
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppInitializer(),
            new \PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer(
                function () use (&$order) {
                    $order[] = 'build';

                    return new AppRequest();
                },
                fn() => new AppResponse()
            )
        ))->load();
        $events = $container->get(EventStrategy::class);
        $events->attach(RequestStarted::class, function () use (&$order): void {
            $order[] = 'reset';
        });
        $order = [];

        (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[], []])))->run(
            function () use (&$order): void {
                $order[] = 'handle';
            }
        );

        // The first two builds are the runner's start-up check that the
        // factory builds a new object on each call.
        $this->assertSame(['build', 'build', 'reset', 'build', 'handle', 'reset', 'build', 'handle'], $order);
    }

    public function testStopsAfterMaxRequests(): void
    {
        $container = TestApp::boot();
        $loop = new ScriptedRequestLoop($this->mixedRequests(3), true);
        $runner = new WorkerRunner($container, new WorkerSettings(7), $loop);

        $handled = $runner->run(function (): void {
        });

        $this->assertSame(7, $handled);
        $this->assertSame(7, $loop->calls);
    }

    public function testReadsMaxRequestsFromTheEnvironment(): void
    {
        $_SERVER['MAX_REQUESTS'] = '4';
        $container = TestApp::boot();
        $loop = new ScriptedRequestLoop($this->mixedRequests(1), true);

        $handled = (new WorkerRunner($container, null, $loop))->run(function (): void {
        });

        $this->assertSame(4, $handled);
    }

    public function testAThrownExceptionDoesNotStopTheNextRequest(): void
    {
        $container = TestApp::boot();
        $loop = new ScriptedRequestLoop([
            ['get' => ['name' => 'one']],
            ['get' => ['name' => 'boom']],
            ['get' => ['name' => 'three']],
        ]);
        $runner = new WorkerRunner($container, new WorkerSettings(0), $loop);

        $handled = $runner->run(function (Request $request, Response $response): void {
            if ($request->getParam('name') === 'boom') {
                $response->setHeader('X-Half-Written', 'yes');
                throw new RuntimeException('handler failed');
            }

            $name = $request->getParam('name');
            $response->setBody(is_string($name) ? $name : '');
            $response->send();
        });

        $this->assertSame(3, $handled);
        $this->assertSame(['one', 'three'], array_column(AppResponse::$sent, 'body'));
        $this->assertArrayNotHasKey('X-Half-Written', AppResponse::$sent[1]['headers']);

        /** @var TestLogger $logger */
        $logger = $container->get(LoggerStrategy::class);
        $this->assertCount(1, $logger->entries);
        $this->assertSame('critical', $logger->entries[0][0]);
        $this->assertStringContainsString('handler failed', $logger->entries[0][1]);
        $this->assertInstanceOf(RuntimeException::class, $logger->entries[0][2]['exception']);
    }

    public function testFailuresWithoutALoggerGoToErrorLog(): void
    {
        $container = TestApp::boot(false);
        $log = tempnam(sys_get_temp_dir(), 'fpi');
        $previous = ini_set('error_log', (string) $log);

        try {
            $handled = (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[], []])))
                ->run(function (): void {
                    throw new RuntimeException('no logger here');
                });
        } finally {
            ini_set('error_log', (string) $previous);
        }

        $this->assertSame(2, $handled);
        $this->assertSame(2, substr_count((string) file_get_contents((string) $log), 'no logger here'));
        unlink((string) $log);
    }

    public function testRunsExactlyOnceOutsideWorkerMode(): void
    {
        $container = TestApp::boot();
        $calls = 0;

        $handled = (new WorkerRunner($container))->run(function () use (&$calls): void {
            $calls++;
        });

        $this->assertSame(1, $handled);
        $this->assertSame(1, $calls);
    }

    public function testPicksTheSingleRequestLoopOutsideFrankenPhp(): void
    {
        $runner = new WorkerRunner(TestApp::boot());
        $loop = (fn() => $this->loop)->call($runner);

        $this->assertInstanceOf(SingleRequestLoop::class, $loop);
    }

    public function testHandlerGetsTheAppsOwnRequestAndResponse(): void
    {
        $container = TestApp::boot();
        $received = [];

        (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[]])))
            ->run(function (Request $request, Response $response) use (&$received): void {
                $received = [$request, $response];
            });

        $this->assertInstanceOf(AppRequest::class, $received[0]);
        $this->assertInstanceOf(AppResponse::class, $received[1]);
    }

    public function testRefusesToStartWhenThePlatformDidNotLoadLast(): void
    {
        $container = TestApp::boot(true, false);

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('Load FrankenPhpInitializer after every other initializer');

        (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[]])))->run(function (): void {
        });
    }

    public function testRefusesToStartWithoutAResetter(): void
    {
        $container = new class extends TestContainer {
            public function get(string $abstract): object
            {
                if ($abstract === \PHPNomad\Di\Interfaces\Resetter::class) {
                    throw new \PHPNomad\Di\Exceptions\DiException('not bound');
                }

                return parent::get($abstract);
            }
        };
        (new \PHPNomad\Loader\Bootstrapper(
            $container,
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\EventsInitializer(),
            new \PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppInitializer(),
            new \PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer(fn() => new AppRequest(), fn() => new AppResponse())
        ))->load();

        $this->expectException(WorkerConfigurationException::class);
        $this->expectExceptionMessage('No PHPNomad\Di\Interfaces\Resetter is bound');

        (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[]])))->run(function (): void {
        });
    }
}
