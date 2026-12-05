<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Map;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * The nodes and edges that NeighborhoodSearch::around() found.
 *
 * The neighborhood contains the nodes within the hops, with the node searched
 * around first and then the nodes in the order reached. Iterate the nodes with
 * `foreach ($neighborhood->nodes as $node => $props)`. The neighborhood also
 * contains the hops to each node, and every edge between the nodes, with the
 * edge properties as stored in the graph.
 */
final class Neighborhood
{
    /**
     * @param Node\Nodes $nodes
     *   the nodes and the node props, with the node searched around first
     * @param Id\IdMap<Id\NodeId, int> $hops
     *   the fewest hops to each node, by node id
     * @param Edge\Edges $edges
     *   the edges between the nodes
     * @param bool $truncated
     *   whether the search stopped at the maximum number of nodes in a neighborhood
     */
    public function __construct(
        public readonly Node\Nodes $nodes,
        private readonly Id\IdMap $hops,
        public readonly Edge\Edges $edges,
        public readonly bool $truncated,
    ) {
    }

    /**
     * Gets the fewest hops from the node searched around to a node of the
     * neighborhood.
     *
     * @throws \OutOfBoundsException
     *   when the node is not in the neighborhood
     */
    public function hops(Node\NodeInterface|Id\NodeId $node): int
    {
        $id = $node instanceof Node\NodeInterface ? $node->id() : $node;

        return $this->hops->get($id) ?? throw new \OutOfBoundsException(sprintf('No node "%s" in the neighborhood', $id));
    }
}
