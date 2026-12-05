<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

use Dpi\Graph\Props;

/**
 * A test on one property of a node or edge. Works the same in every adapter.
 *
 * Every operator except `!=` is false for a missing property. The operators <,
 * <=, > and >= compare only a number with a number, or a string with a string.
 *
 * @phpstan-import-type PropValue from Props\PropsInterface
 */
final readonly class Condition
{
    /**
     * @param PropValue $value
     *   a non-empty list for Op::In, otherwise a scalar
     */
    private function __construct(
        public string $prop,
        public Op $op,
        public mixed $value,
    ) {
        Props\Props::assertKey($prop);

        if (Op::In === $op) {
            if (!is_array($value) || [] === $value) {
                throw new \InvalidArgumentException("'in' needs a non-empty list of scalars");
            }
        } elseif (!is_scalar($value)) {
            throw new \InvalidArgumentException("Condition on '{$prop}' needs a scalar value");
        }
    }

    public static function eq(string $prop, bool|int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Eq,
            value: $value,
        );
    }

    public static function ne(string $prop, bool|int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Ne,
            value: $value,
        );
    }

    public static function lt(string $prop, int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Lt,
            value: $value,
        );
    }

    public static function lte(string $prop, int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Lte,
            value: $value,
        );
    }

    public static function gt(string $prop, int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Gt,
            value: $value,
        );
    }

    public static function gte(string $prop, int|float|string $value): self
    {
        return new self(
            prop: $prop,
            op: Op::Gte,
            value: $value,
        );
    }

    /**
     * @param iterable<bool|int|float|string> $values
     */
    public static function in(string $prop, iterable $values): self
    {
        return new self(
            prop: $prop,
            op: Op::In,
            value: iterator_to_array($values, false),
        );
    }

    /**
     * Whether $props pass every condition in $conditions.
     *
     * @param iterable<Condition> $conditions
     * @param array<string,mixed> $props
     *   True when $conditions is empty
     */
    public static function all(iterable $conditions, array $props): bool
    {
        foreach ($conditions as $condition) {
            if (!$condition->matches($props[$condition->prop] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tests the condition on a property value.
     *
     * Pass null when the property is missing.
     */
    public function matches(mixed $actual): bool
    {
        if (null === $actual) {
            return Op::Ne === $this->op;
        }

        return match ($this->op) {
            Op::Eq => self::same($actual, $this->value),
            Op::Ne => !self::same($actual, $this->value),
            Op::In => in_array(true, array_map(static fn (mixed $v): bool => self::same($actual, $v), (array) $this->value), true),
            Op::Lt => (self::compare($actual, $this->value) ?? 1) < 0,
            Op::Lte => (self::compare($actual, $this->value) ?? 1) <= 0,
            Op::Gt => (self::compare($actual, $this->value) ?? -1) > 0,
            Op::Gte => (self::compare($actual, $this->value) ?? -1) >= 0,
        };
    }

    private static function same(mixed $a, mixed $b): bool
    {
        return (is_int($a) || is_float($a)) && (is_int($b) || is_float($b)) ? 0 === ($a <=> $b) : $a === $b;
    }

    private static function compare(mixed $a, mixed $b): ?int
    {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a <=> $b;
        }

        return is_string($a) && is_string($b) ? strcmp($a, $b) <=> 0 : null;
    }
}
