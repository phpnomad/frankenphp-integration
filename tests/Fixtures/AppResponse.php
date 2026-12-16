<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Response;

/**
 * Stands in for an app's own Response. send() records what it would send in
 * a public sink, since headers cannot go out under the CLI.
 */
class AppResponse implements Response
{
    /** @var list<array{status: int, headers: array<string, string>, body: string}> */
    public static array $sent = [];

    protected int $status = 200;

    /** @var array<string, string> */
    protected array $headers = [];

    protected string $body = '';

    protected ?string $errorMessage = null;

    public function setStatus(int $code) { $this->status = $code; return $this; }
    public function getStatus(): int { return $this->status; }
    public function setHeader(string $name, string $value) { $this->headers[$name] = $value; return $this; }
    public function getHeader(string $name) { return $this->headers[$name] ?? null; }
    public function getHeaders(): array { return $this->headers; }
    public function setBody(string $body) { $this->body = $body; return $this; }
    public function setJson($data) { $this->body = (string) json_encode($data); return $this->setHeader('Content-Type', 'application/json'); }
    public function getJson(): array { $d = json_decode($this->body, true); return is_array($d) ? $d : []; }
    public function getBody(): string { return $this->body; }
    public function setError(string $message, int $code = 400) { $this->errorMessage = $message; return $this->setStatus($code)->setJson(['error' => $message]); }
    public function getErrorMessage(): ?string { return $this->errorMessage; }
    public function getResponse() { return $this; }

    public function send(): void
    {
        self::$sent[] = ['status' => $this->status, 'headers' => $this->headers, 'body' => $this->body];
    }

    public function withMarker(string $marker): self
    {
        return $this->setHeader('X-Marker', $marker);
    }
}
