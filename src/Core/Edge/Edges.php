<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Edge;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A map of edges to edge properties, in insertion order.
 *
 * @phpstan-import-type EdgeArray from EdgeWithProps
 *
 * @implements \ArrayAccess<Edge, Props\EdgePropsInterface>
 * @implements \IteratorAggregate<Edge, Props\EdgePropsInterface>
 */
final class Edges implements \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * @var Id\IdMap<Edge, EdgeWithProps>
     */
    private Id\IdMap $entries;

    public function __construct()
    {
        $this->entries = new Id\IdMap();
    }

    public function __clone()
    {
        $this->entries = clone $this->entries;
    }

    /**
     * Collects the edges from a source or the store.
     *
     * @param iterable<Edge, Props\EdgePropsInterface> $edges
     */
    public static function of(iterable $edges): self
    {
        $map = new self();
        foreach ($edges as $edge => $props) {
            $map[$edge] = $props;
        }

        return $map;
    }

    public function has(Edge $id): bool
    {
        return isset($this->entries[$id]);
    }

    /**
     * The edge with properties, or null when the edge is not in the map.
     */
    public function get(Edge $id): ?EdgeWithProps
    {
        return $this->entries->get($id);
    }

    /**
     * @return list<Edge>
     *   in order
     */
    public function ids(): array
    {
        return $this->entries->keys();
    }

    /**
     * @return list<EdgeArray>
     *   the properties of each edge, plus `from` and `to`, in order
     */
    public function toArray(): array
    {
        return array_map(static fn (EdgeWithProps $edge): array => $edge->toArray(), $this->entries->values());
    }

    /**
     * @param Edge $offset
     */
    public function offsetExists(mixed $offset): bool
    {
        return $this->has($offset);
    }

    /**
     * @param Edge $offset
     *
     * @throws \OutOfBoundsException
     *   when the edge is not in the map
     */
    public function offsetGet(mixed $offset): Props\EdgePropsInterface
    {
        return ($this->entries->get($offset) ?? throw new \OutOfBoundsException(sprintf('No edge "%s"', $offset)))->props;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!$offset instanceof Edge) {
            throw new \InvalidArgumentException('Edges are keyed by Edge, got ' . get_debug_type($offset));
        }
        $this->entries[$offset] = new EdgeWithProps($offset, $value);
    }

    /**
     * @param Edge $offset
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->entries[$offset]);
    }

    /**
     * @return \Generator<Edge, Props\EdgePropsInterface>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->entries as $id => $entry) {
            yield $id => $entry->props;
        }
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
