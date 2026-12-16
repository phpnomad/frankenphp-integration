<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Events\Interfaces\Event;
use PHPNomad\Events\Interfaces\EventStrategy;

class TestEventStrategy implements EventStrategy
{
    /** @var array<string, list<callable>> */
    private array $listeners = [];

    /** @var list<string> */
    public array $broadcasts = [];

    public function broadcast(Event $event): void
    {
        $this->broadcasts[] = get_class($event);
        foreach ($this->listeners[get_class($event)] ?? [] as $listener) {
            $listener($event);
        }
    }

    public function attach(string $event, callable $action, ?int $priority = null): void
    {
        $this->listeners[$event][] = $action;
    }

    public function detach(string $event, callable $action, ?int $priority = null): void
    {
    }
}
