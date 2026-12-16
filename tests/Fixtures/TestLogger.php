<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Logger\Interfaces\LoggerStrategy;
use PHPNomad\Logger\Traits\CanLogException;

class TestLogger implements LoggerStrategy
{
    use CanLogException;

    /** @var list<array{string, string, array<mixed>}> */
    public array $entries = [];

    public function emergency(string $message, array $context = []): void { $this->entries[] = ['emergency', $message, $context]; }
    public function alert(string $message, array $context = []): void { $this->entries[] = ['alert', $message, $context]; }
    public function critical(string $message, array $context = []): void { $this->entries[] = ['critical', $message, $context]; }
    public function error(string $message, array $context = []): void { $this->entries[] = ['error', $message, $context]; }
    public function warning(string $message, array $context = []): void { $this->entries[] = ['warning', $message, $context]; }
    public function notice(string $message, array $context = []): void { $this->entries[] = ['notice', $message, $context]; }
    public function info(string $message, array $context = []): void { $this->entries[] = ['info', $message, $context]; }
    public function debug(string $message, array $context = []): void { $this->entries[] = ['debug', $message, $context]; }
}
