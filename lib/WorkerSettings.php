<?php

namespace PHPNomad\FrankenPhp\Integration;

/**
 * Runtime settings for WorkerRunner.
 */
class WorkerSettings
{
    public const DEFAULT_MAX_REQUESTS = 500;

    /**
     * @param int $maxRequests How many requests one worker serves before it
     *                         stops so FrankenPHP starts a fresh one. 0 means
     *                         no limit.
     */
    public function __construct(protected int $maxRequests = self::DEFAULT_MAX_REQUESTS)
    {
        if ($maxRequests < 0) {
            throw new \InvalidArgumentException('maxRequests must be 0 or more.');
        }
    }

    /**
     * Reads MAX_REQUESTS from the server variables (set by the Caddyfile's
     * worker `env` line) or the process environment. Falls back to 500 when
     * it is missing or not a whole number of 0 or more.
     */
    public static function fromEnvironment(): self
    {
        $value = $_SERVER['MAX_REQUESTS'] ?? $_ENV['MAX_REQUESTS'] ?? getenv('MAX_REQUESTS');

        if (is_int($value)) {
            $value = (string) $value;
        }

        if (is_string($value) && ctype_digit(trim($value))) {
            return new self((int) trim($value));
        }

        return new self();
    }

    public function getMaxRequests(): int
    {
        return $this->maxRequests;
    }
}
