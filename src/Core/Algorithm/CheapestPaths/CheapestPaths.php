<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Traversal;

/**
 * Finds the cheapest simple paths (no repeated nodes), cheapest first. The
 * price of a path is the sum of an edge property (the query weight). With a
 * cost cap, the sum of a second edge property must be at most the cap maximum.
 * For example: cheapest by distance, within a time budget.
 *
 * A search skips edges without a non-negative weight (and cost). Paths with
 * equal price are in no fixed order.
 */
interface CheapestPaths extends Algorithm\Algorithm
{
    /**
     * @return list<Traversal\Path>
     *
     * @phpstan-impure
     */
    public function find(CheapestPathsQuery $query): array;
}
