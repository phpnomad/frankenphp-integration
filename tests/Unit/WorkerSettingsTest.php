<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Unit;

use InvalidArgumentException;
use PHPNomad\FrankenPhp\Integration\WorkerSettings;
use PHPUnit\Framework\TestCase;

class WorkerSettingsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['MAX_REQUESTS'], $_ENV['MAX_REQUESTS']);
        putenv('MAX_REQUESTS');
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
}
