<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Auth\Interfaces\User;
use PHPNomad\Http\Interfaces\Request;

/**
 * Stands in for an app's own Request, such as the service kernel's.
 */
class AppRequest implements Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $params
     */
    public function __construct(
        protected array $headers = [],
        protected array $params = [],
        protected string $body = '',
        protected ?User $user = null
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }

        return new self($headers, $_GET);
    }

    public function getHeader(string $name) { return $this->headers[strtolower($name)] ?? null; }
    public function setHeader(string $name, $value): void { $this->headers[strtolower($name)] = $value; }
    public function getHeaders(): array { return $this->headers; }
    public function getParam(string $name) { return $this->params[$name] ?? null; }
    public function hasParam(string $name): bool { return array_key_exists($name, $this->params); }
    public function setParam(string $name, $value): void { $this->params[$name] = $value; }
    public function removeParam(string $name): void { unset($this->params[$name]); }
    public function getBody(): string { return $this->body; }
    public function getParams(): array { return $this->params; }
    public function getUser(): ?User { return $this->user; }

    public function setUser(User $user): self
    {
        $this->user = $user;

        return $this;
    }
}
