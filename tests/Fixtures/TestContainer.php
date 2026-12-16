<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Di\Exceptions\DiException;
use PHPNomad\Di\Interfaces\CanReset;
use PHPNomad\Di\Interfaces\HasBindings;
use PHPNomad\Di\Interfaces\InstanceProvider;
use PHPNomad\Di\Interfaces\Resetter;
use ReflectionClass;
use ReflectionNamedType;

/**
 * A small container that behaves like phpnomad/di-container where it
 * matters here: bindings replace earlier ones, every built object is cached
 * for the life of the container, and reset() visits built CanReset objects.
 */
class TestContainer implements InstanceProvider, HasBindings, Resetter
{
    /** @var array<string, string|callable> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, string> abstract => group key, so one bind() shares one object */
    private array $groups = [];

    public int $resetCalls = 0;

    public function bind(string $concrete, string $abstract, string ...$abstracts)
    {
        $group = $concrete . '#' . spl_object_id(new \stdClass()) . uniqid();
        foreach (array_merge([$abstract], $abstracts) as $a) {
            $this->bindings[$a] = $concrete;
            $this->groups[$a] = $group;
            unset($this->instances[$a]);
        }

        return $this;
    }

    public function bindFactory(string $abstract, callable $factory)
    {
        $this->bindings[$abstract] = $factory;
        $this->groups[$abstract] = $abstract;
        unset($this->instances[$abstract]);

        return $this;
    }

    public function get(string $abstract): object
    {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $group = $this->groups[$abstract] ?? null;
        if ($group !== null) {
            foreach ($this->groups as $other => $otherGroup) {
                if ($otherGroup === $group && isset($this->instances[$other])) {
                    return $this->instances[$abstract] = $this->instances[$other];
                }
            }
        }

        $concrete = $this->bindings[$abstract] ?? $abstract;
        $object = is_callable($concrete) ? $concrete() : $this->build($concrete);

        if (!$object instanceof $abstract) {
            throw new DiException("Built object is not a $abstract");
        }

        return $this->instances[$abstract] = $object;
    }

    public function reset(): void
    {
        $this->resetCalls++;
        $seen = [spl_object_id($this) => true];
        foreach ($this->instances as $instance) {
            if (isset($seen[spl_object_id($instance)])) {
                continue;
            }
            $seen[spl_object_id($instance)] = true;
            if ($instance instanceof CanReset) {
                $instance->reset();
            }
        }
    }

    private function build(string $class): object
    {
        if (!class_exists($class)) {
            throw new DiException("Nothing bound for $class");
        }

        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new DiException("Cannot build $class");
        }

        $args = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()
                && !($param->isDefaultValueAvailable() && !isset($this->bindings[$type->getName()]))) {
                $args[] = $this->get($type->getName());
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } else {
                throw new DiException("Cannot resolve \${$param->getName()} of $class");
            }
        }

        return $reflection->newInstanceArgs($args);
    }
}
