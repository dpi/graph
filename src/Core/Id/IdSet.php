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
 * A set of ids.
 *
 * Class is shared between Node, Edge, Paths, and only one at a time.
 * Code should signify which type of ID and value using PHP template documentation.
 *
 * The set only contains one of NodeId, Edge, PathId.
 * Insertion order is preserved.
 *
 * Write with `$set->add($id)`
 * Read with `foreach ($set as $id)`.
 *
 * Adding an existing id does nothing, and does not change the existing position.
 *
 * @template T of NodeId|Edge\Edge|PathId
 *
 * @implements \IteratorAggregate<int, T>
 */
final class IdSet implements \IteratorAggregate, \Countable
{
    /**
     * @var array<int, T>
     *   keyed by spl_object_id() of the id
     */
    private array $ids = [];

    /**
     * @param T ...$ids
     */
    public function add(NodeId|Edge\Edge|PathId ...$ids): void
    {
        foreach ($ids as $id) {
            $this->ids[spl_object_id($id)] ??= $id;
        }
    }

    /**
     * @param T $id
     */
    public function has(NodeId|Edge\Edge|PathId $id): bool
    {
        return isset($this->ids[spl_object_id($id)]);
    }

    /**
     * @return list<T>
     *   in order
     */
    public function values(): array
    {
        return array_values($this->ids);
    }

    /**
     * @return \Generator<int, T>
     */
    public function getIterator(): \Generator
    {
        yield from $this->values();
    }

    public function count(): int
    {
        return count($this->ids);
    }
}
