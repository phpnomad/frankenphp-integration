<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use InvalidArgumentException;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPUnit\Framework\TestCase;

class WorkerSettingsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['MAX_REQUESTS'], $_ENV['MAX_REQUESTS'], $_SERVER['WORKER_MAX_AGE'], $_ENV['WORKER_MAX_AGE']);
        putenv('MAX_REQUESTS');
        putenv('WORKER_MAX_AGE');
    }

    public function testDefaultsTo500(): void
    {
        $this->assertSame(500, WorkerSettings::fromEnvironment()->getMaxRequests());
        $this->assertSame(500, (new WorkerSettings())->getMaxRequests());
    }

    public function testReadsServerVariableFirst(): void
    {
        $_SERVER['MAX_REQUESTS'] = '250';
        putenv('MAX_REQUESTS=900');

        $this->assertSame(250, WorkerSettings::fromEnvironment()->getMaxRequests());
    }

    public function testReadsProcessEnvironment(): void
    {
        putenv('MAX_REQUESTS=900');

        $this->assertSame(900, WorkerSettings::fromEnvironment()->getMaxRequests());
    }

    public function testZeroMeansNoLimit(): void
    {
        $_SERVER['MAX_REQUESTS'] = '0';

        $this->assertSame(0, WorkerSettings::fromEnvironment()->getMaxRequests());
    }

    public function testIgnoresValuesThatAreNotWholeNumbers(): void
    {
        $_SERVER['MAX_REQUESTS'] = 'lots';

        $this->assertSame(500, WorkerSettings::fromEnvironment()->getMaxRequests());
    }

    public function testRejectsNegativeLimits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WorkerSettings(-1);
    }

    public function testMaxAgeDefaultsToNoLimit(): void
    {
        $this->assertSame(0, (new WorkerSettings())->getMaxAgeSeconds());
        $this->assertSame(0, (new WorkerSettings(500))->getMaxAgeSeconds());
        $this->assertSame(0, WorkerSettings::fromEnvironment()->getMaxAgeSeconds());
    }

    public function testTakesMaxAgeAsTheSecondArgument(): void
    {
        $settings = new WorkerSettings(10, 300);

        $this->assertSame(10, $settings->getMaxRequests());
        $this->assertSame(300, $settings->getMaxAgeSeconds());
    }

    public function testRejectsNegativeMaxAge(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WorkerSettings(500, -1);
    }

    public function testReadsMaxAgeFromServerVariableThenProcessEnvironment(): void
    {
        putenv('WORKER_MAX_AGE=900');
        $this->assertSame(900, WorkerSettings::fromEnvironment()->getMaxAgeSeconds());

        $_SERVER['WORKER_MAX_AGE'] = '250';
        $this->assertSame(250, WorkerSettings::fromEnvironment()->getMaxAgeSeconds());
    }

    public function testMaxAgeIgnoresValuesThatAreNotWholeNumbers(): void
    {
        foreach (['soon', '-5', '1.5', ''] as $value) {
            $_SERVER['WORKER_MAX_AGE'] = $value;

            $this->assertSame(0, WorkerSettings::fromEnvironment()->getMaxAgeSeconds(), "value: '$value'");
        }
    }

    public function testBothSettingsAreReadTogether(): void
    {
        $_SERVER['MAX_REQUESTS'] = '40';
        $_SERVER['WORKER_MAX_AGE'] = '60';

        $settings = WorkerSettings::fromEnvironment();

        $this->assertSame(40, $settings->getMaxRequests());
        $this->assertSame(60, $settings->getMaxAgeSeconds());
    }

    public function testShouldStopIsOptional(): void
    {
        $this->assertNull((new WorkerSettings())->getShouldStop());
        $this->assertNull(WorkerSettings::fromEnvironment()->getShouldStop());

        $settings = new WorkerSettings(0, 0, fn(): bool => true);
        $this->assertNotNull($settings->getShouldStop());
        $this->assertTrue(($settings->getShouldStop())());
    }
}
