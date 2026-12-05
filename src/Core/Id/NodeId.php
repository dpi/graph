<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Id;

use Dpi\Graph\Props;

/**
 * A node id: a value, and the property that stores the value.
 *
 * When $property is null, the value is stored in the adapter id property (`id` by default).
 *
 * Each id has one NodeId object (see NodeIdRepository), so compare ids with `===`.
 * Use IdMap or IdSet for maps.
 * A NodeId cannot be cloned or serialized. Use toData() and fromData() instead.
 *
 * All NodeId must be constructed via NodeIdRepository.
 */
final class NodeId implements \Stringable, \JsonSerializable
{
    /**
     * @internal NodeIdRepository creates node ids
     */
    private function __construct(
        public readonly string $value,
        public readonly ?string $property = null,
    ) {
    }

    /**
     * Returns the id for a value in a property.
     *
     * - An int value becomes a string.
     * - A null property means the adapter id property.
     * - When $id is a NodeId, it is returned directly without checking NodeIdRepository.
     *
     * @throws \InvalidArgumentException
     *   when the property is not a valid property name
     */
    public static function of(self|string|int $id, ?string $property = null): self
    {
        if ($id instanceof self) {
            return $id;
        }
        if (null !== $property) {
            Props\Props::assertKey($property);
        }

        return NodeIdRepository::get((string) $id, $property);
    }

    /**
     * @param iterable<self|string|int> $ids
     *
     * @return list<self>
     */
    public static function list(iterable $ids): array
    {
        $list = [];
        foreach ($ids as $id) {
            $list[] = self::of($id);
        }

        return $list;
    }

    /**
     * @return list<string>
     *   the values of the ids
     */
    public static function values(self ...$ids): array
    {
        return array_map(static fn (self $id): string => $id->value, array_values($ids));
    }

    /**
     * The id as plain data: the value, or {property: value} when the id has a
     * property.
     *
     * @return string|array<string, string>
     */
    public function toData(): string|array
    {
        return null === $this->property ? $this->value : [$this->property => $this->value];
    }

    /**
     * Returns the id for plain data from toData(): a value (an int becomes a
     * string), or {property: value}.
     *
     * @throws \InvalidArgumentException
     *   when the data is neither a value nor {property: value}
     */
    public static function fromData(mixed $data): self
    {
        if (is_string($data) || is_int($data)) {
            return self::of($data);
        }
        if (is_array($data) && 1 === count($data) && is_string(array_key_first($data)) && (is_string($value = array_first($data)) || is_int($value))) {
            return self::of($value, array_key_first($data));
        }

        throw new \InvalidArgumentException(sprintf('A node id is a value, or {property: value}, got %s', get_debug_type($data)));
    }

    /**
     * The value, or `property:value` when the id has a property.
     */
    public function __toString(): string
    {
        return null === $this->property ? $this->value : "{$this->property}:{$this->value}";
    }

    /**
     * @return string|array<string, string>
     *   toData()
     */
    public function jsonSerialize(): string|array
    {
        return $this->toData();
    }

    public function __destruct()
    {
        NodeIdRepository::forget($this);
    }

    private function __clone()
    {
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException(sprintf('A NodeId is not serialized, as a copy would be a second object for "%s": serialize its data', $this));
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A NodeId is not unserialized: NodeId::fromData() its data');
    }
}
