<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Reachable;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Traversal;

/**
 * Finds every node within the query hops of the start (not including the
 * start), with the fewest hops to each node, sorted by hops, then by id.
 * Direction::In follows edges backwards, to find the nodes that lead to the
 * start.
 *
 * The search reaches a terminal node, but does not continue past the terminal
 * node. The `via` of each node is the node one hop closer to the start (the
 * lowest id, in byte order).
 */
interface Reachable extends Algorithm\Algorithm
{
    /**
     * @phpstan-impure
     */
    public function find(ReachableQuery $query): Traversal\ReachableResult;
}
