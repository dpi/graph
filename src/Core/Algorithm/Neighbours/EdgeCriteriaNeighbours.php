<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Neighbours;

use Dpi\Graph\Adapter;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Traversal;

/**
 * Reads the edges with the adapter edges() method, filtered by start or end
 * node. Every adapter uses an index for this filter and reads the edges at
 * once. Without criteria, edges() reads every edge.
 */
final readonly class EdgeCriteriaNeighbours implements Neighbours
{
    public function __construct(
        private Adapter\GraphAdapterInterface $adapter,
    ) {
    }

    public function find(NeighboursQuery $query): Edge\Edges
    {
        if ([] === $query->ids) {
            return new Edge\Edges();
        }
        $criteria = Traversal\Direction::Out === $query->direction ? new Filter\Criteria\EdgeCriteria(from: $query->ids) : new Filter\Criteria\EdgeCriteria(to: $query->ids);

        return Edge\Edges::of($this->adapter->edges($criteria));
    }
}
