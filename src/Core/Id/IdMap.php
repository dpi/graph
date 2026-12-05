<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Id;

use Dpi\Graph\Edge;

/**
 * A map of IDs.
 *
 * Class is shared between Node, Edge, Paths, and only one at a time.
 * Code should signify which type of ID and value using PHP template documentation.
 *
 * Keys are one of NodeId, Edge, PathId.
 * Values may be anything the caller desires.
 * Insertion order is preserved.
 *
 * Write with `$map[$id] = $value`
 * Read with `foreach ($map as $id => $value)`.
 *
 * @template K of NodeId|Edge\Edge|PathId
 * @template V
 *
 * @implements \ArrayAccess<K, V>
 * @implements \IteratorAggregate<K, V>
 */
final class IdMap implements \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * @var array<int, array{0: K, 1: V}>
     *   keyed by spl_object_id() of the key
     */
    private array $entries = [];

    /**
     * @param K $offset
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->entries[spl_object_id($offset)]);
    }

    /**
     * @param K $offset
     *
     * @return V
     *
     * @throws \OutOfBoundsException
     *   when the id is not in the map
     */
    public function offsetGet(mixed $offset): mixed
    {
        $entry = $this->entries[spl_object_id($offset)] ?? throw new \OutOfBoundsException(sprintf('No "%s"', $offset));

        return $entry[1];
    }

    /**
     * The value for $id, or $default when $id is not in the map.
     *
     * @template D
     *
     * @param K $id
     * @param D $default
     *
     * @return V|D
     */
    public function get(NodeId|Edge\Edge|PathId $id, mixed $default = null): mixed
    {
        $entry = $this->entries[spl_object_id($id)] ?? null;

        return null === $entry ? $default : $entry[1];
    }

    /**
     * @param K|null $offset
     * @param V $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (null === $offset) {
            throw new \InvalidArgumentException('An IdMap is keyed by NodeId, Edge or PathId: it has no `$map[] =`');
        }
        $this->entries[spl_object_id($offset)] = [$offset, $value];
    }

    /**
     * @param K $offset
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->entries[spl_object_id($offset)]);
    }

    /**
     * @return list<K>
     *   in order
     */
    public function keys(): array
    {
        return array_column($this->entries, 0);
    }

    /**
     * @return list<V>
     *   in order
     */
    public function values(): array
    {
        return array_column($this->entries, 1);
    }

    /**
     * @return \Generator<K, V>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->entries as [$id, $value]) {
            yield $id => $value;
        }
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
