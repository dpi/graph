<?php

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * All nodes and edges that one origin adds to the graph, with properties.
 *
 * For example, the manifest of a page has the page node, the nodes for its
 * URLs, and one edge per link.
 *
 * Properties never include `origins` (Origins::PROP), because Plan::between()
 * calculates `origins`. Adding the same node or edge twice merges the
 * properties, and the later properties win. An edge to a node outside the
 * manifest is written only when the node exists in the graph (see
 * Plan::skipped()).
 */
final class Manifest implements \Countable
{
    private Node\Nodes $nodes;

    private Edge\Edges $edges;

    /**
     * @param Id\NodeId $origin
     *   the source node of every node and edge in the manifest, such as a page
     *   node
     */
    public function __construct(
        public readonly Id\NodeId $origin,
    ) {
        $this->nodes = new Node\Nodes();
        $this->edges = new Edge\Edges();
    }

    /**
     * @param Props\NodePropsInterface|array<string,mixed> $props
     *
     * @throws \InvalidArgumentException
     *   on invalid properties, or when the properties have `id` or `origins`
     */
    public function addNode(Node\NodeInterface $node, Props\NodePropsInterface|array $props = []): void
    {
        $props = is_array($props) ? Props\NodeProps::of($props) : $props;
        $props->assertNotReserved('id', Origins::PROP);

        $this->nodes[$node] = $this->nodes->has($node) ? $this->nodes[$node]->with($props) : $props;
    }

    /**
     * @param Props\EdgePropsInterface|array<string,mixed> $props
     *
     * @throws \InvalidArgumentException
     *   on invalid properties, or when the properties have `from`, `to` or
     *   `origins`
     */
    public function addEdge(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface|array $props = []): void
    {
        $props = is_array($props) ? Props\EdgeProps::of($props) : $props;
        $props->assertNotReserved(Origins::PROP);
        $id = Edge\Edge::of(new Node\Node($from), new Node\Node($to));

        $this->edges[$id] = $this->edges->has($id) ? $this->edges[$id]->with($props) : $props;
    }

    /**
     * The nodes, in insertion order.
     */
    public function nodes(): Node\Nodes
    {
        return clone $this->nodes;
    }

    public function hasNode(Id\NodeId $id): bool
    {
        return $this->nodes->has($id);
    }

    /**
     * The properties of the node with $id, or null when the node is not in the
     * manifest.
     */
    public function node(Id\NodeId $id): ?Props\NodePropsInterface
    {
        return $this->nodes->has($id) ? $this->nodes[$id] : null;
    }

    /**
     * The edges, in insertion order.
     */
    public function edges(): Edge\Edges
    {
        return clone $this->edges;
    }

    /**
     * The properties of the edge from $from to $to, or null when the edge is
     * not in the manifest.
     */
    public function edge(Id\NodeId $from, Id\NodeId $to): ?Props\EdgePropsInterface
    {
        $id = Edge\Edge::of(new Node\Node($from), new Node\Node($to));

        return $this->edges->get($id)?->props;
    }

    public function isEmpty(): bool
    {
        return 0 === $this->count();
    }

    /**
     * The number of nodes plus the number of edges.
     */
    public function count(): int
    {
        return count($this->nodes) + count($this->edges);
    }
}
