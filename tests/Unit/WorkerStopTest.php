<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\ScriptedRequestLoop;
use PHPNomad\FrankenPhp\Integration\Tests\Fixtures\TestApp;
use PHPNomad\FrankenPhp\Integration\WorkerRunner;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The age limit and the stop check end a worker after the request in hand.
 */
class WorkerStopTest extends TestCase
{
    private string $log = '';

    private string|false $previousLog = false;

    protected function setUp(): void
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'fpi');
        $this->previousLog = ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
        @unlink($this->log);
    }

    /**
     * A runner whose clock the test moves by hand.
     */
    private function runner(WorkerSettings $settings, ScriptedRequestLoop $loop, float &$clock): WorkerRunner
    {
        $container = TestApp::boot();

        return new class($container, $settings, $loop, null, $clock) extends WorkerRunner {
            public function __construct($container, $settings, $loop, $onError, private float &$clock)
            {
                parent::__construct($container, $settings, $loop, $onError);
            }

            protected function now(): float
            {
                return $this->clock;
            }
        };
    }

    /**
     * @return list<array{get: array<string, string>}>
     */
    private function requests(): array
    {
        return [['get' => ['name' => 'a']]];
    }

    public function testStopsAfterTheRequestThatReachesTheMaxAge(): void
    {
        $clock = 1000.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $runner = $this->runner(new WorkerSettings(0, 300), $loop, $clock);
        // Each request takes 100 seconds.
        $handled = $runner->run(function () use (&$clock): void {
            $clock += 100.0;
        });

        // Ages after each request: 100, 200, 300. The third reaches the limit.
        $this->assertSame(3, $handled);
        $this->assertSame(3, $loop->calls);
    }

    public function testTheAgeIsMeasuredFromTheStartOfRunAndTheRequestInHandIsServed(): void
    {
        $clock = 1000.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $runner = $this->runner(new WorkerSettings(0, 1), $loop, $clock);
        $clock = 5000.0;

        // One long request pushes the age far past the limit.
        $handled = $runner->run(function () use (&$clock): void {
            $clock += 100000.0;
        });

        $this->assertSame(1, $handled);
    }

    public function testZeroMaxAgeNeverStopsTheWorker(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $runner = $this->runner(new WorkerSettings(5, 0), $loop, $clock);

        $handled = $runner->run(function () use (&$clock): void {
            $clock += 1.0e9;
        });

        $this->assertSame(5, $handled);
    }

    public function testMaxRequestsWinsWhenItComesFirst(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $runner = $this->runner(new WorkerSettings(2, 300), $loop, $clock);

        $handled = $runner->run(function () use (&$clock): void {
            $clock += 10.0;
        });

        $this->assertSame(2, $handled);
    }

    public function testMaxAgeWinsWhenItComesFirst(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $runner = $this->runner(new WorkerSettings(100, 30), $loop, $clock);

        $handled = $runner->run(function () use (&$clock): void {
            $clock += 10.0;
        });

        $this->assertSame(3, $handled);
    }

    public function testTheLoopEndingStillStopsTheWorker(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop([['get' => ['name' => 'a']], ['get' => ['name' => 'b']]]);
        $runner = $this->runner(new WorkerSettings(0, 300), $loop, $clock);

        $this->assertSame(2, $runner->run(function (): void {
        }));
    }

    public function testShouldStopEndsTheWorkerAfterTheRequestInHand(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $served = 0;
        $settings = new WorkerSettings(0, 0, function () use (&$served): bool {
            return $served >= 4;
        });
        $runner = $this->runner($settings, $loop, $clock);

        $handled = $runner->run(function () use (&$served): void {
            $served++;
        });

        $this->assertSame(4, $handled);
    }

    public function testShouldStopIsAskedAfterEachRequestAndOnlyThen(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $asked = 0;
        $settings = new WorkerSettings(3, 0, function () use (&$asked): bool {
            $asked++;

            return false;
        });

        $this->runner($settings, $loop, $clock)->run(function (): void {
        });

        $this->assertSame(3, $asked);
    }

    public function testAFailingShouldStopIsReportedAndTheWorkerKeepsServing(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $settings = new WorkerSettings(3, 0, function (): bool {
            throw new RuntimeException('store unreadable');
        });

        $handled = $this->runner($settings, $loop, $clock)->run(function (): void {
        });

        $this->assertSame(3, $handled);
        $this->assertStringContainsString('the stop check failed', (string) file_get_contents($this->log));
        $this->assertStringContainsString('store unreadable', (string) file_get_contents($this->log));
    }

    public function testMaxAgeAndShouldStopWorkTogether(): void
    {
        $clock = 0.0;
        $loop = new ScriptedRequestLoop($this->requests(), true);
        $served = 0;
        $settings = new WorkerSettings(0, 1000, function () use (&$served): bool {
            return $served >= 2;
        });

        $handled = $this->runner($settings, $loop, $clock)->run(function () use (&$served): void {
            $served++;
        });

        $this->assertSame(2, $handled);
    }
}
