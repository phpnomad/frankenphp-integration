<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Auth\Interfaces\Action;
use PHPNomad\Auth\Interfaces\User;

class NamedUser implements User
{
    public function __construct(public string $name)
    {
    }

    public function getId(): int
    {
        return crc32($this->name);
    }

    public function getEmail(): string
    {
        return $this->name . '@example.com';
    }

    public function canDoAction(Action $action): bool
    {
        return false;
    }

    public function getIdentity(): array
    {
        return ['id' => $this->getId()];
    }
}
