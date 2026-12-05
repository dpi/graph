<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Reachable;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Traversal;

/**
 * Breadth-first search in PHP (CompactGraph::reachable()), on the part of the
 * graph within the query hops.
 */
final readonly class BreadthFirstReachable implements Reachable
{
    public function __construct(
        private Algorithm\Search\Source\SearchSourceInterface $source,
        private Adapter\Storage\StorageIds $ids,
    ) {
    }

    public function find(ReachableQuery $query): Traversal\ReachableResult
    {
        $from = $this->ids->qualified($query->from);
        $exploration = $this->source->explore($from, $query->maxHops, new Algorithm\Search\SearchScope(
            filter: $query->filter,
            direction: $query->direction,
            terminals: $query->terminals,
        ));
        $exploration->reachAll();

        return Algorithm\Search\Route\RouteHydrator::reached($exploration->graph()->reachable($from, $query->maxHops), $exploration->routeData(...), $this->ids);
    }
}
