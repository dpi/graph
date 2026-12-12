<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

/**
 * Implements PropsInterface: stores the values, checks the values once at
 * creation, and provides all read methods.
 *
 * A class that uses PropsTrait reserves the keys from reserved(). By default, reserved() is empty.
 *
 * A value is a scalar, or a flat list of scalars of one type. Some engines
 * (Neo4j) cannot store a list of mixed types, so mixed lists are not allowed
 * anywhere.
 *
 * @phpstan-import-type PropValue from PropsInterface
 * @phpstan-import-type PropsArray from PropsInterface
 */
trait PropsTrait
{
    /**
     * @var PropsArray
     */
    private readonly array $values;

    /**
     * Private, because PropsInterface creates props only with of().
     *
     * @param array<mixed> $values
     *
     * @throws \InvalidArgumentException
     *   when a key or value is invalid, or a key is reserved by the class
     */
    final private function __construct(array $values)
    {
        if (array_is_list($values) && [] !== $values) {
            throw new \InvalidArgumentException('Properties must be a map, not a list');
        }
        $reserved = static::reserved();
        foreach ($values as $key => $value) {
            if ('' === (string) $key) {
                throw new \InvalidArgumentException('A property name cannot be empty');
            }
            if (in_array($key, $reserved, true)) {
                throw new \InvalidArgumentException("Property '{$key}' is reserved");
            }
            if (!self::isValidValue($value)) {
                throw new \InvalidArgumentException("Property '{$key}' must be a scalar or a flat list of scalars of one type");
            }
        }
        /* @var PropsArray $values */
        $this->values = $values;
    }

    /**
     * @param PropsInterface|array<mixed> $props
     */
    final public static function of(PropsInterface|array $props = []): static
    {
        return $props instanceof static ? $props : new static(values: $props instanceof PropsInterface ? $props->toArray() : $props);
    }

    final public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    /**
     * @template T
     *
     * @param T $default
     *   when the property is missing
     *
     * @return PropValue|T
     */
    final public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    final public function string(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    final public function int(string $key): ?int
    {
        $value = $this->values[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    final public function number(string $key): int|float|null
    {
        $value = $this->values[$key] ?? null;

        return is_int($value) || is_float($value) ? $value : null;
    }

    final public function bool(string $key): ?bool
    {
        $value = $this->values[$key] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * @return list<string>|null
     */
    final public function strings(string $key): ?array
    {
        $value = $this->values[$key] ?? null;
        if (!is_array($value)) {
            return null;
        }
        $strings = array_filter($value, is_string(...));

        return count($strings) === count($value) ? array_values($strings) : null;
    }

    final public function equals(PropsInterface $other): bool
    {
        return self::sorted($this->values) === self::sorted($other->toArray());
    }

    final public function hash(): string
    {
        return md5(serialize(self::sorted($this->values)));
    }

    /**
     * @param PropsInterface|array<mixed> $props
     */
    #[\NoDiscard]
    final public function with(PropsInterface|array $props): static
    {
        return new static([...$this->values, ...($props instanceof PropsInterface ? $props->toArray() : $props)]);
    }

    #[\NoDiscard]
    final public function without(string ...$keys): static
    {
        return new static(array_diff_key($this->values, array_flip($keys)));
    }

    final public function assertNotReserved(string ...$keys): void
    {
        foreach ($keys as $key) {
            if ($this->has($key)) {
                throw new \InvalidArgumentException("Property '{$key}' is reserved");
            }
        }
    }

    /**
     * @return PropsArray
     */
    final public function toArray(): array
    {
        return $this->values;
    }

    final public function offsetExists(mixed $offset): bool
    {
        return isset($this->values[$offset]);
    }

    /**
     * @return PropValue|null
     */
    final public function offsetGet(mixed $offset): mixed
    {
        return $this->values[$offset] ?? null;
    }

    final public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new \LogicException('Props are read only: use with()');
    }

    final public function offsetUnset(mixed $offset): never
    {
        throw new \LogicException('Props are read only: use without()');
    }

    /**
     * @return \ArrayIterator<string, PropValue>
     */
    final public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->values);
    }

    final public function count(): int
    {
        return count($this->values);
    }

    /**
     * The keys reserved by the class, which the store uses for this props type.
     *
     * A store may opt to implement its own props classes, and reserve its own property names if it desires.
     *
     * @return list<string>
     */
    protected static function reserved(): array
    {
        return [];
    }

    private static function isValidValue(mixed $value): bool
    {
        if (is_scalar($value)) {
            return true;
        }
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        $types = [];
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                return false;
            }
            $types[get_debug_type($item)] = true;
        }

        return count($types) <= 1;
    }

    /**
     * @param PropsArray $values
     *
     * @return PropsArray
     */
    private static function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
