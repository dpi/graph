<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Exploration;

use Dpi\Graph\Algorithm;

/**
 * The part of the graph around a start node that a search has read so far, as a
 * CompactGraph. The search can read more when needed.
 */
interface ExplorationInterface
{
    public function graph(): Algorithm\Search\Graph\CompactGraph;

    /**
     * The number of hops from the start that graph() has in full: every path
     * from the start of up to hops() edges is in the graph.
     *
     * @return int<0, max>
     */
    public function hops(): int;

    /**
     * Reads further from the start, up to the maximum hops. Returns false when
     * nothing new was read: the start does not exist or fails the filter, the
     * maximum hops are already read, or the last read found no new node.
     */
    public function deepen(): bool;

    /**
     * Reads everything within the maximum hops.
     */
    public function reachAll(): void;

    /**
     * The full data of the found nodes and edges.
     *
     * @param list<string> $ids
     *   qualified ids
     * @param list<array{0: string, 1: string}> $edges
     *   [from, to] qualified ids, as stored (not reversed)
     */
    public function routeData(array $ids, array $edges): Algorithm\Search\Route\RouteData;
}
