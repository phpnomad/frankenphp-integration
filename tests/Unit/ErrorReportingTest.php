<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Loops\SingleRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\AppResponse;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ScriptedRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestApp;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestLogger;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ThrowingEndStore;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ThrowsOnDestruct;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Logger\Interfaces\LoggerStrategy;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class ErrorReportingTest extends TestCase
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
    }

    private function errorLog(): string
    {
        return (string) file_get_contents($this->log);
    }

    public function testWorkerModeWritesTheFullTraceToTheErrorLogEvenWithALoggerBound(): void
    {
        $container = TestApp::boot(true);
        $runner = new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[], []]));

        $handled = $runner->run(function (): void {
            throw new RuntimeException('traced failure');
        });

        $this->assertSame(2, $handled);
        $log = $this->errorLog();
        $this->assertSame(2, substr_count($log, 'FrankenPHP worker request failed: RuntimeException: traced failure'));
        $this->assertStringContainsString('Stack trace:', $log);
        $this->assertStringContainsString('#0 ', $log);

        /** @var TestLogger $logger */
        $logger = $container->get(LoggerStrategy::class);
        $this->assertCount(2, $logger->entries, 'The logger gets the failure as well as the error log.');
    }

    public function testWorkerModeCallsTheErrorCallbackAndKeepsServing(): void
    {
        $container = TestApp::boot();
        $seen = [];
        $runner = new WorkerRunner(
            $container,
            new WorkerSettings(0),
            new ScriptedRequestLoop([['get' => ['n' => '1']], ['get' => ['n' => '2']], ['get' => ['n' => '3']]]),
            function (Throwable $e) use (&$seen): void {
                $seen[] = $e->getMessage();
                throw new RuntimeException('callback failed');
            }
        );

        $handled = $runner->run(function ($request, Response $response): void {
            if ($request->getParam('n') !== '3') {
                throw new RuntimeException('failed ' . $request->getParam('n'));
            }
            $response->setBody('third');
            $response->send();
        });

        $this->assertSame(3, $handled);
        $this->assertSame(['failed 1', 'failed 2'], $seen);
        $this->assertSame(['third'], array_column(AppResponse::$sent, 'body'));
        $this->assertStringContainsString('the error callback failed too', $this->errorLog());
    }

    public function testSingleRequestModeReportsEndsTheRequestAndRethrows(): void
    {
        $container = TestApp::boot(true);
        $called = false;
        $runner = new WorkerRunner(
            $container,
            new WorkerSettings(0),
            new SingleRequestLoop(),
            function () use (&$called): void {
                $called = true;
            }
        );

        try {
            $runner->run(function (): void {
                throw new RuntimeException('single failure');
            });
            $this->fail('The runner must rethrow in single-request mode.');
        } catch (RuntimeException $e) {
            $this->assertSame('single failure', $e->getMessage());
        }

        $this->assertFalse($container->get(CurrentRequestStore::class)->isActive(), 'end() ran before the rethrow.');
        $this->assertFalse($called, 'The error callback is for worker mode only.');
        $log = $this->errorLog();
        $this->assertStringContainsString('PHPNomad request failed: RuntimeException: single failure', $log);
        $this->assertStringNotContainsString('FrankenPHP worker', $log);

        /** @var TestLogger $logger */
        $logger = $container->get(LoggerStrategy::class);
        $this->assertCount(1, $logger->entries);
    }

    /**
     * @return array{int, string, string}
     */
    private function runScript(string $mode): array
    {
        $script = __DIR__ . '/../Fixtures/scripts/single-request-failure.php';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($mode)
            . ' ' . escapeshellarg($this->log);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    public function testSingleRequestModeReachesTheAppsExceptionHandler(): void
    {
        [$status, $stdout] = $this->runScript('handler');

        $this->assertSame('handled: classic boom', $stdout);
        // PHP exits 0 when an exception handler handles the exception, the
        // same as for a plain front controller.
        $this->assertSame(0, $status);
    }

    public function testSingleRequestModeLeavesUncaughtExceptionsToPhp(): void
    {
        [$status, $stdout] = $this->runScript('plain');

        $this->assertSame(255, $status);
        $this->assertStringNotContainsString('not reached', $stdout);
        $log = $this->errorLog();
        $this->assertStringContainsString('PHP Fatal error:  Uncaught RuntimeException: classic boom', $log);
        $this->assertStringContainsString('PHPNomad request failed: RuntimeException: classic boom', $log);
    }

    public function testAFailingEndIsReportedAndTheWorkerKeepsServing(): void
    {
        $container = TestApp::boot();
        $container->bind(ThrowingEndStore::class, CurrentRequestStore::class);

        $handled = (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[], [], []])))
            ->run(function ($request, Response $response): void {
                $response->setBody('ok');
                $response->send();
            });

        $this->assertSame(3, $handled);
        $this->assertCount(3, AppResponse::$sent);
        $this->assertSame(
            3,
            substr_count($this->errorLog(), 'FrankenPHP worker cleanup after a request failed: RuntimeException: destructor failed during end()')
        );
    }

    public function testAFailingGarbageCollectionIsReportedAndTheWorkerKeepsServing(): void
    {
        $container = TestApp::boot();

        $handled = (new WorkerRunner($container, new WorkerSettings(0), new ScriptedRequestLoop([[], [], []])))
            ->run(function ($request, Response $response): void {
                ThrowsOnDestruct::makeCycle();
                $response->setBody('ok');
                $response->send();
            });

        $this->assertSame(3, $handled);
        $this->assertCount(3, AppResponse::$sent);
        $this->assertStringContainsString('destructor failed during gc', $this->errorLog());
    }
}
