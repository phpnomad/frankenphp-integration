<?php

namespace PHPNomad\FrankenPhp\Integration;

use Closure;

/**
 * Runtime settings for WorkerRunner.
 */
class WorkerSettings
{
    public const DEFAULT_MAX_REQUESTS = 500;

    public const DEFAULT_MAX_AGE_SECONDS = 0;

    /**
     * @var Closure(): bool|null
     */
    protected ?Closure $shouldStop = null;

    /**
     * @param int $maxRequests How many requests one worker serves before it
     *                         stops so FrankenPHP starts a fresh one. 0 means
     *                         no limit.
     * @param int $maxAgeSeconds How many seconds a worker may run before it
     *                           stops so FrankenPHP starts a fresh one. The
     *                           runner checks after each request, so a request
     *                           in hand is always finished. 0 means no limit.
     * @param callable(): bool|null $shouldStop Called after each request. When
     *                                          it returns true, the worker
     *                                          stops. Use it for a check that
     *                                          is specific to your app, such as
     *                                          a config file that changed.
     */
    public function __construct(
        protected int $maxRequests = self::DEFAULT_MAX_REQUESTS,
        protected int $maxAgeSeconds = self::DEFAULT_MAX_AGE_SECONDS,
        ?callable $shouldStop = null
    ) {
        if ($maxRequests < 0) {
            throw new \InvalidArgumentException('maxRequests must be 0 or more.');
        }

        if ($maxAgeSeconds < 0) {
            throw new \InvalidArgumentException('maxAgeSeconds must be 0 or more.');
        }

        $this->shouldStop = $shouldStop === null ? null : Closure::fromCallable($shouldStop);
    }

    /**
     * Reads MAX_REQUESTS and WORKER_MAX_AGE from the server variables (set by
     * the Caddyfile's worker `env` line) or the process environment. Each one
     * falls back to its default when it is missing or not a whole number of 0
     * or more. The defaults are 500 requests and no age limit.
     */
    public static function fromEnvironment(): self
    {
        return new self(
            self::readWholeNumber('MAX_REQUESTS', self::DEFAULT_MAX_REQUESTS),
            self::readWholeNumber('WORKER_MAX_AGE', self::DEFAULT_MAX_AGE_SECONDS)
        );
    }

    private static function readWholeNumber(string $name, int $default): int
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        if (is_int($value)) {
            $value = (string) $value;
        }

        if (is_string($value) && ctype_digit(trim($value))) {
            return (int) trim($value);
        }

        return $default;
    }

    public function getMaxRequests(): int
    {
        return $this->maxRequests;
    }

    public function getMaxAgeSeconds(): int
    {
        return $this->maxAgeSeconds;
    }

    /**
     * @return Closure(): bool|null
     */
    public function getShouldStop(): ?Closure
    {
        return $this->shouldStop;
    }
}
