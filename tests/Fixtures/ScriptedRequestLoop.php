<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\FrankenPhp\Integration\Interfaces\RequestLoop;

/**
 * Plays a list of requests through the runner the way FrankenPHP does: it
 * sets the superglobals for each request, runs the handler, and reports
 * whether more requests are waiting.
 */
class ScriptedRequestLoop implements RequestLoop
{
    public int $calls = 0;

    /**
     * @param list<array{server?: array<string, string>, get?: array<string, string>}> $requests
     * @param bool $endless Repeat the list forever, so only the runner's limit stops it.
     */
    public function __construct(protected array $requests, protected bool $endless = false)
    {
    }

    public function next(callable $handler): bool
    {
        $count = count($this->requests);
        if ($count === 0 || (!$this->endless && $this->calls >= $count)) {
            return false;
        }

        $request = $this->requests[$this->calls % $count];
        $this->calls++;

        $_SERVER = array_merge(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], $request['server'] ?? []);
        $_GET = $request['get'] ?? [];

        $handler();

        return $this->endless || $this->calls < $count;
    }
}
