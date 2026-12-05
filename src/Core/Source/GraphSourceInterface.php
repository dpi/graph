<?php

declare(strict_types=1);

namespace Dpi\Graph\Source;

use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;

/**
 * A graph to load into a store, such as the demo data, or a generated graph for
 * benchmarks.
 */
interface GraphSourceInterface
{
    public function nodeCount(): int;

    /**
     * The maximum number of edges the source can yield.
     *
     * Two edges with the same start and end nodes count as one.
     */
    public function edgeCount(): int;

    /**
     * The nodes, keyed by node object.
     *
     * A generator can yield one node at a time (`yield $node => $props`), so a
     * large source does not need every node in memory. A small source can
     * return a Nodes map.
     *
     * @return iterable<Node\NodeInterface, Props\NodePropsInterface>
     */
    public function nodes(): iterable;

    /**
     * The edges, keyed by Edge, like nodes() (`yield $edge => $props`).
     *
     * @return iterable<Edge\Edge, Props\EdgePropsInterface>
     */
    public function edges(): iterable;

    /**
     * @return iterable<Path\PathWithProps>
     *   saved paths
     */
    public function paths(): iterable;

    /**
     * Start and end pairs for route searches.
     *
     * A random walk of up to $hops edges connects each pair, so a path exists
     * between the two nodes (without filters). A source always returns the same
     * pairs.
     *
     * @return list<Endpoints>
     */
    public function pairs(int $count, int $hops): array;
}
