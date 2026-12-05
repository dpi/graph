<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Graph;

/**
 * A path that CompactGraph::cheapestPaths() is still building.
 *
 * @internal
 */
final readonly class PartialPath
{
    /**
     * @param list<int> $nodes
     *   the indexes of the nodes visited so far, in order
     * @param array<int,true> $visited
     *   the same nodes as a set, for fast cycle checks
     */
    public function __construct(
        public float $weight,
        // The insertion order, so that paths of equal weight come out in a
        // fixed order.
        public int $seq,
        public float $cost,
        public int $at,
        public array $nodes,
        public array $visited,
    ) {
    }
}
