<?php

namespace Smoke;

use PHPNomad\Logger\Interfaces\LoggerStrategy;
use PHPNomad\Logger\Traits\CanLogException;

class StderrLogger implements LoggerStrategy
{
    use CanLogException;

    private function write(string $level, string $message): void
    {
        file_put_contents('php://stderr', "[smoke-logger] $level $message\n");
    }

    public function emergency(string $message, array $context = []): void { $this->write('emergency', $message); }
    public function alert(string $message, array $context = []): void { $this->write('alert', $message); }
    public function critical(string $message, array $context = []): void { $this->write('critical', $message); }
    public function error(string $message, array $context = []): void { $this->write('error', $message); }
    public function warning(string $message, array $context = []): void { $this->write('warning', $message); }
    public function notice(string $message, array $context = []): void { $this->write('notice', $message); }
    public function info(string $message, array $context = []): void { $this->write('info', $message); }
    public function debug(string $message, array $context = []): void { $this->write('debug', $message); }
}
