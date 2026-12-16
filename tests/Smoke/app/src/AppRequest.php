<?php

namespace Smoke;

use PHPNomad\Auth\Interfaces\User;
use PHPNomad\Http\Interfaces\Request;

/** The app's own Request, built from the superglobals like a service kernel's. */
final class AppRequest implements Request
{
    public function __construct(
        private array $headers = [],
        private array $params = [],
        private string $body = '',
        private ?User $user = null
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

        $params = $_GET;
        $body = '';
        if (str_contains($headers['content-type'] ?? '', 'application/json')) {
            $body = (string) file_get_contents('php://input');
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $params = array_merge($params, $decoded);
            }
        }

        return new self($headers, $params, $body);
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
}
