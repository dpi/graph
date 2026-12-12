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
 * The properties of a node, edge or saved path: a map of non-empty names to
 * scalars, or to flat lists of scalars of one type.
 *
 * An adapter may reject names its engine cannot store or query
 * (UnsupportedPropertyNameException).
 *
 * Props are immutable: with() and without() return a changed copy of the same
 * class. Two props objects are equal (equals(), hash()) when the keys and
 * values match, even with different classes.
 *
 * @phpstan-type PropValue scalar|list<scalar>
 * @phpstan-type PropsArray array<string, PropValue>
 *
 * @extends \ArrayAccess<string, PropValue>
 * @extends \IteratorAggregate<string, PropValue>
 */
interface PropsInterface extends \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * Creates props of this class.
     *
     * @param PropsInterface|array<mixed> $props
     *
     * @throws \InvalidArgumentException
     *   when a key or value is invalid, or a key is reserved by this class
     */
    public static function of(self|array $props = []): static;

    public function has(string $key): bool;

    /**
     * @template T
     *
     * @param T $default
     *   when the property is missing
     *
     * @return PropValue|T
     */
    public function get(string $key, mixed $default = null): mixed;

    /**
     * The property value, or null when the property is missing or is not a
     * string.
     */
    public function string(string $key): ?string;

    /**
     * The property value, or null when the property is missing or is not an
     * int.
     */
    public function int(string $key): ?int;

    /**
     * The property value, or null when the property is missing or is not an int
     * or float.
     */
    public function number(string $key): int|float|null;

    /**
     * The property value, or null when the property is missing or is not a
     * bool.
     */
    public function bool(string $key): ?bool;

    /**
     * The property value, or null when the property is missing or is not a list
     * of strings. An empty list counts as a list of strings.
     *
     * @return list<string>|null
     */
    public function strings(string $key): ?array;

    /**
     * Whether both props objects have the same properties and values. Key order
     * and class do not matter.
     */
    public function equals(self $other): bool;

    /**
     * A hash of the properties. Equal props objects (equals()) have the same
     * hash.
     */
    public function hash(): string;

    /**
     * Returns a copy with $props added.
     *
     * $props replaces existing properties with the same name.
     *
     * @param PropsInterface|array<mixed> $props
     *
     * @throws \InvalidArgumentException
     *   when a key or value is invalid, or a key is reserved by this class
     */
    #[\NoDiscard]
    public function with(self|array $props): static;

    /**
     * Returns a copy without the named properties.
     */
    #[\NoDiscard]
    public function without(string ...$keys): static;

    /**
     * @throws \InvalidArgumentException
     *   when the props contain any of $keys
     */
    public function assertNotReserved(string ...$keys): void;

    /**
     * @return PropsArray
     */
    public function toArray(): array;
}
