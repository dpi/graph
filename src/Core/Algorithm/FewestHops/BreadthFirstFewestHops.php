<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\FewestHops;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Traversal;

/**
 * Breadth-first search in PHP. The search reads the graph outward from the
 * start until the search finds the end, so the work depends on the distance to
 * the end, not on the query hops.
 */
final readonly class BreadthFirstFewestHops implements FewestHops
{
    public function __construct(
        private Algorithm\Search\Source\SearchSourceInterface $source,
        private Adapter\Storage\StorageIds $ids,
    ) {
    }

    public function find(FewestHopsQuery $query): ?Traversal\Path
    {
        [$from, $to] = $this->ids->qualifiedList($query->from, $query->to);
        $exploration = $this->source->explore($from, $query->maxHops, new Algorithm\Search\SearchScope(filter: $query->filter));

        while ($exploration->deepen()) {
            $route = $exploration->graph()->fewestHops($from, $to, $exploration->hops());
            if (null !== $route) {
                return Algorithm\Search\Route\RouteHydrator::paths([$route], $exploration->routeData(...))[0];
            }
        }

        return null;
    }
}
