<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;

/**
 * Uniform-cost search in PHP (CompactGraph::cheapestPaths()), on the part of
 * the graph within the query hops.
 */
final readonly class UniformCostCheapestPaths implements CheapestPaths
{
    public function __construct(
        private Algorithm\Search\Source\SearchSourceInterface $source,
        private Adapter\Storage\StorageIds $ids,
    ) {
    }

    public function find(CheapestPathsQuery $query): array
    {
        [$from, $to] = $this->ids->qualifiedList($query->from, $query->to);
        $exploration = $this->source->explore($from, $query->maxHops, new Algorithm\Search\SearchScope(
            weightProp: $query->weightProp,
            costProp: $query->costCap?->prop,
            filter: $query->filter,
        ));
        $exploration->reachAll();
        $routes = $exploration->graph()->cheapestPaths($from, $to, $query->limit, $query->maxHops, null !== $query->costCap, $query->costCap?->max);

        return Algorithm\Search\Route\RouteHydrator::paths($routes, $exploration->routeData(...));
    }
}
