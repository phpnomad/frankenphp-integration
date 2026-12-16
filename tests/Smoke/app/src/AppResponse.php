<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Response;

/** The app's own Response, shaped like the service kernel's. */
class AppResponse implements Response
{
    protected int $status = 200;
    protected array $headers = [];
    protected string $body = '';
    protected ?string $errorMessage = null;

    public function setStatus(int $code) { $this->status = $code; return $this; }
    public function getStatus(): int { return $this->status; }
    public function setHeader(string $name, string $value) { $this->headers[$name] = $value; return $this; }
    public function getHeader(string $name) { return $this->headers[$name] ?? null; }
    public function getHeaders(): array { return $this->headers; }
    public function setBody(string $body) { $this->body = $body; $this->errorMessage = null; return $this; }
    public function setJson($data) { $this->body = (string) json_encode($data); $this->errorMessage = null; return $this->setHeader('Content-Type', 'application/json'); }
    public function getJson(): array { $d = json_decode($this->body, true); return is_array($d) ? $d : []; }
    public function getBody(): string { return $this->body; }
    public function setError(string $message, int $code = 400) { $this->setStatus($code)->setJson(['error' => $message]); $this->errorMessage = $message; return $this; }
    public function getErrorMessage(): ?string { return $this->errorMessage; }
    public function getResponse() { return $this; }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
