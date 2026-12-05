<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;

/**
 * A graph to load into a store.
 *
 * Examples are the demo data, or a generated graph for benchmarks.
 */
interface GraphSourceInterface
{
    /**
     * Estimates how many nodes nodes() yields.
     *
     * The estimate sets the progress bar total when loading the source, so it
     * does not need to be exact. For example, an entity source counts the entity
     * ids, though nodes() also yields bundle nodes and skips deleted entities.
     * Counting can be slow for a large source, e.g. a file system source lists
     * every file.
     */
    public function nodeCount(): int;

    /**
     * Estimates how many edges edges() yields.
     *
     * Two edges with the same start and end nodes count as one. Some sources
     * only know the edge count after nodes() runs, and return 0 before then.
     */
    public function edgeCount(): int;

    /**
     * Gets the node props, keyed by node object.
     *
     * A generator can yield one node at a time (`yield $node => $props`), so a
     * large source does not need every node in memory. A small source can
     * return a Nodes map.
     *
     * @return iterable<Node\NodeInterface, Props\NodePropsInterface>
     */
    public function nodes(): iterable;

    /**
     * Gets the edge props, keyed by Edge.
     *
     * A generator can yield one edge at a time (`yield $edge => $props`), the
     * same as nodes().
     *
     * @return iterable<Edge\Edge, Props\EdgePropsInterface>
     */
    public function edges(): iterable;

    /**
     * Gets the saved paths.
     *
     * @return iterable<Path\PathWithProps>
     */
    public function paths(): iterable;

    /**
     * Gets start and end pairs for route searches.
     *
     * A random walk of up to $hops edges connects each pair. A path between the
     * two nodes exists when no filters apply. The same arguments always return
     * the same pairs.
     *
     * @param int $count
     *   the number of pairs, e.g. 100
     * @param int $hops
     *   the most edges between the start and end nodes
     *
     * @return list<Endpoints>
     */
    public function pairs(int $count, int $hops): array;
}
