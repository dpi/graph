<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * The graph data for one origin, read before a change: the nodes and edges of
 * the origin, plus the nodes and edges in a Manifest.
 *
 * Plan::between() compares a Snapshot with a Manifest.
 *
 * read() finds the nodes and edges of the origin by following the origin edges,
 * one level at a time.
 */
final class Snapshot
{
    /**
     * @param Node\Nodes $nodes
     *   the requested nodes that exist in the graph
     * @param Edge\Edges $edges
     *   all read edges
     */
    private function __construct(
        public readonly Id\NodeId $origin,
        private readonly Node\Nodes $nodes,
        private readonly Edge\Edges $edges,
    ) {
    }

    /**
     * Reads the graph data for the origin of $wanted, plus every node and edge
     * in $wanted.
     */
    public static function read(GraphStoreInterface $graph, Manifest $wanted): self
    {
        $origin = $wanted->origin;
        $nodes = new Node\Nodes();
        /** @var Id\IdSet<Id\NodeId> $missing */
        $missing = new Id\IdSet();
        $edges = new Edge\Edges();

        // Reads all unread nodes in $ids at once.
        $load = static function (array $ids) use ($graph, $nodes, $missing): void {
            $unread = array_filter($ids, static fn (Id\NodeId $id): bool => !$nodes->has($id) && !$missing->has($id))
                |> array_values(...);
            if ([] === $unread) {
                return;
            }
            foreach ($graph->nodes(new Filter\Criteria\NodeCriteria(ids: $unread)) as $node => $props) {
                $nodes[$node] = $props;
            }
            foreach ($unread as $id) {
                if (!$nodes->has($id)) {
                    $missing->add($id);
                }
            }
        };

        // Start with the origin node and the manifest nodes. Then follow the
        // origin edges to the origin nodes, one level at a time: one read for
        // the nodes of each level, and one read in each direction for the edges
        // of each level.
        /** @var Id\IdSet<Id\NodeId> $followed */
        $followed = new Id\IdSet();
        $level = [$origin, ...$wanted->nodes()->ids()];
        while ([] !== $level) {
            $load($level);
            $present = [];
            foreach ($level as $id) {
                if (!$followed->has($id)) {
                    $followed->add($id);
                    if ($nodes->has($id)) {
                        $present[] = $id;
                    }
                }
            }

            $others = [];
            foreach ([Traversal\Direction::Out, Traversal\Direction::In] as $direction) {
                $read = [] === $present ? new Edge\Edges() : $graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
                    ids: $present,
                    direction: $direction,
                ));
                self::record($edges, $read);
                foreach ($read as $edge => $props) {
                    if ($props->hasOrigin($origin)) {
                        $others[] = (Traversal\Direction::Out === $direction ? $edge->to : $edge->from)->id();
                    }
                }
            }
            $load($others);

            $level = [];
            foreach ($others as $other) {
                if (!$followed->has($other) && $nodes->has($other) && $nodes[$other]->hasOrigin($origin)) {
                    $level[] = $other;
                }
            }
        }

        // Read both nodes of each manifest edge, and read the manifest edges,
        // from any start node.
        $ends = $starts = [];
        foreach ($wanted->edges()->ids() as $edge) {
            [$from, $to] = [$edge->from->id(), $edge->to->id()];
            array_push($ends, $from, $to);
            if (!$followed->has($from)) {
                $followed->add($from);
                $starts[] = $from;
            }
        }
        $load($ends);
        if ([] !== $starts) {
            self::record($edges, $graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
                ids: $starts,
            )));
        }

        return new self(
            origin: $origin,
            nodes: $nodes,
            edges: $edges,
        );
    }

    /**
     * Adds the edges in $read to $edges, the collection of all read edges.
     */
    private static function record(Edge\Edges $edges, Edge\Edges $read): void
    {
        foreach ($read as $edge => $props) {
            $edges[$edge] = $props;
        }
    }

    /**
     * The node properties in the graph (including `origins`).
     *
     * Null when the node is not in the graph, or was not requested.
     */
    public function node(Id\NodeId $id): ?Props\NodePropsInterface
    {
        return $this->nodes->has($id) ? $this->nodes[$id] : null;
    }

    /**
     * Whether the node was requested and exists in the graph.
     */
    public function hasNode(Id\NodeId $id): bool
    {
        return $this->nodes->has($id);
    }

    /**
     * The requested nodes that exist in the graph, with the graph properties.
     */
    public function nodes(): Node\Nodes
    {
        return clone $this->nodes;
    }

    /**
     * The edge properties in the graph (including `origins`).
     *
     * Null when the edge is not in the graph, or was not read.
     */
    public function edge(Id\NodeId $from, Id\NodeId $to): ?Props\EdgePropsInterface
    {
        $id = Edge\Edge::of(new Node\Node($from), new Node\Node($to));

        return $this->edges->get($id)?->props;
    }

    /**
     * All read edges.
     */
    public function edges(): Edge\Edges
    {
        return clone $this->edges;
    }

    /**
     * The graph data for the origin, as a Manifest: the nodes and edges of the
     * origin, without `origins`.
     */
    public function manifest(): Manifest
    {
        $list = new Manifest($this->origin);
        foreach ($this->nodes as $node => $props) {
            if ($props->hasOrigin($this->origin)) {
                $list->addNode($node, $props->without(Origins::PROP));
            }
        }
        foreach ($this->edges as $id => $props) {
            if ($props->hasOrigin($this->origin)) {
                $list->addEdge($id->from->id(), $id->to->id(), $props->without(Origins::PROP));
            }
        }

        return $list;
    }
}
