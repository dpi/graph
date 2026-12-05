<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Path;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A map of saved paths, in insertion order.
 *
 * Write with `$map[$path->id] = $path`
 * Read with `foreach ($map as $pathId => $path)`.
 *
 * The key is the path id, because each id has one saved path. Setting an
 * existing id replaces the earlier path.
 *
 * @implements \ArrayAccess<Id\PathId, PathWithProps>
 * @implements \IteratorAggregate<Id\PathId, PathWithProps>
 *
 * @phpstan-import-type PropsArray from Props\PropsInterface
 */
final class Paths implements \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * @var Id\IdMap<Id\PathId, PathWithProps>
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
     * Collects the saved paths from a source or the store.
     *
     * @param iterable<PathWithProps> $paths
     */
    public static function of(iterable $paths): self
    {
        $map = new self();
        foreach ($paths as $path) {
            $map->entries[$path->id] = $path;
        }

        return $map;
    }

    public function has(Id\PathId $id): bool
    {
        return isset($this->entries[$id]);
    }

    /**
     * The saved path for the id, or null when the id is not in the map.
     */
    public function get(Id\PathId $id): ?PathWithProps
    {
        return $this->entries->get($id);
    }

    /**
     * @return list<Id\PathId>
     *   in order
     */
    public function ids(): array
    {
        return $this->entries->keys();
    }

    /**
     * @return array<string, array{nodes: list<string>, props: PropsArray}>
     *   id => path node ids and properties, in order
     */
    public function toArray(): array
    {
        $array = [];
        foreach ($this->entries as $id => $path) {
            $array[$id->value] = $path->toArray();
        }

        return $array;
    }

    /**
     * @param Id\PathId $offset
     */
    public function offsetExists(mixed $offset): bool
    {
        return $this->has($offset);
    }

    /**
     * @param Id\PathId $offset
     *
     * @throws \OutOfBoundsException
     *   when the path is not in the map
     */
    public function offsetGet(mixed $offset): PathWithProps
    {
        return $this->entries->get($offset) ?? throw new \OutOfBoundsException(sprintf('No path "%s"', $offset));
    }

    /**
     * @throws \InvalidArgumentException
     *   when the offset is not the path id
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset !== $value->id) {
            throw new \InvalidArgumentException('Paths are set by the PathId of a PathWithProps: `$map[$path->id] = $path`');
        }
        $this->entries[$offset] = $value;
    }

    /**
     * @param Id\PathId $offset
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->entries[$offset]);
    }

    /**
     * @return \Generator<Id\PathId, PathWithProps>
     */
    public function getIterator(): \Generator
    {
        yield from $this->entries;
    }

    public function count(): int
    {
        return count($this->entries);
    }
}
