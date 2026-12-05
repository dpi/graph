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
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * The writes that update the graph to match a Manifest, for the manifest
 * origin.
 *
 * between() calculates the creates, updates and deletes by comparing the
 * Manifest with a Snapshot. apply() runs the writes, so the changes can be
 * checked first.
 */
final class Plan implements \Countable
{
    /**
     * @param list<NodeChange> $nodes
     * @param list<EdgeChange> $edges
     */
    private function __construct(
        public readonly Id\NodeId $origin,
        private readonly array $nodes,
        private readonly array $edges,
        private readonly Edge\Edges $skipped,
    ) {
    }

    /**
     * Calculates the writes that change the graph from $current to $wanted.
     *
     * @param PropsMergeInterface $propsMerge
     *   how to combine the properties of this origin with the properties from
     *   other origins; by default, the properties of this origin replace the
     *   others (LastWins)
     *
     * @throws \InvalidArgumentException
     *   when the snapshot and the manifest have different origins
     */
    public static function between(Snapshot $current, Manifest $wanted, PropsMergeInterface $propsMerge = new LastWins()): self
    {
        $origin = $wanted->origin;
        if ($current->origin !== $origin) {
            throw new \InvalidArgumentException(sprintf('The snapshot is of "%s", the manifest of "%s"', $current->origin, $origin));
        }

        $nodes = [];
        /** @var Id\IdSet<Id\NodeId> $deleted */
        $deleted = new Id\IdSet();
        foreach ($current->nodes() as $node => $props) {
            $id = $node->id();
            if (!$wanted->hasNode($id) && $props->hasOrigin($origin)) {
                $nodes[] = self::leave($origin, $props, static fn (ChangeType $type, Props\NodePropsInterface $after, Props\NodePropsInterface $before): NodeChange => new NodeChange($type, $id, $after, $before));
                if (ChangeType::Delete === array_last($nodes)->type) {
                    $deleted->add($id);
                }
            }
        }
        foreach ($wanted->nodes() as $node => $props) {
            $id = $node->id();
            $before = $current->node($id);
            $write = self::write($origin, $props, $before, $propsMerge->node(...));
            if (null !== $write) {
                $nodes[] = new NodeChange($write[0], $id, $write[1], $before, $write[2]);
            }
        }

        $edges = [];
        foreach ($current->edges() as $edge => $props) {
            if (null === $wanted->edge($edge->from->id(), $edge->to->id()) && $props->hasOrigin($origin)) {
                $edges[] = self::leave($origin, $props, static fn (ChangeType $type, Props\EdgePropsInterface $after, Props\EdgePropsInterface $before): EdgeChange => new EdgeChange($type, $edge, $after, $before));
            }
        }
        $skipped = new Edge\Edges();
        $exists = static fn (Id\NodeId $id): bool => $wanted->hasNode($id) || ($current->hasNode($id) && !$deleted->has($id));
        foreach ($wanted->edges() as $edge => $props) {
            if (!$exists($edge->from->id()) || !$exists($edge->to->id())) {
                $skipped[$edge] = $props;
                continue;
            }
            $before = $current->edge($edge->from->id(), $edge->to->id());
            $write = self::write($origin, $props, $before, $propsMerge->edge(...));
            if (null !== $write) {
                $edges[] = new EdgeChange($write[0], $edge, $write[1], $before, $write[2]);
            }
        }

        return new self(
            origin: $origin,
            nodes: $nodes,
            edges: $edges,
            skipped: $skipped,
        );
    }

    /**
     * @return list<NodeChange>
     *   the node changes of $type, or all node changes when $type is null
     */
    public function nodes(?ChangeType $type = null): array
    {
        return null === $type ? $this->nodes : array_filter($this->nodes, static fn (NodeChange $op): bool => $op->type === $type)
            |> array_values(...);
    }

    /**
     * @return list<EdgeChange>
     *   the edge changes of $type, or all edge changes when $type is null
     */
    public function edges(?ChangeType $type = null): array
    {
        return null === $type ? $this->edges : array_filter($this->edges, static fn (EdgeChange $op): bool => $op->type === $type)
            |> array_values(...);
    }

    /**
     * The manifest edges that the plan skips, because one edge node is not in
     * the graph.
     *
     * For example, the origin references a node that was deleted, or that is
     * not loaded yet.
     */
    public function skipped(): Edge\Edges
    {
        return clone $this->skipped;
    }

    public function isEmpty(): bool
    {
        return 0 === $this->count();
    }

    /**
     * The number of node changes plus the number of edge changes.
     */
    public function count(): int
    {
        return count($this->nodes) + count($this->edges);
    }

    /**
     * Runs the plan: deletes first, then nodes, then edges, so both nodes exist
     * before an edge is written.
     *
     * Not atomic: after a failure, a new plan from a new Snapshot finishes the
     * work.
     */
    public function apply(GraphStoreInterface $graph): void
    {
        foreach ($this->edges(ChangeType::Delete) as $op) {
            $graph->disconnect($op->from, $op->to);
        }
        foreach ($this->nodes(ChangeType::Delete) as $op) {
            $graph->deleteNode($op->id);
        }
        foreach ($this->nodes as $op) {
            match (true) {
                ChangeType::Delete === $op->type => null,
                [] !== $op->removes => self::rewriteNode($graph, $op->id, $op->props),
                default => $graph->upsertNode($op->id, $op->props),
            };
        }
        foreach ($this->edges as $op) {
            if (ChangeType::Delete === $op->type) {
                continue;
            }
            if ([] !== $op->removes) {
                $graph->disconnect($op->from, $op->to);
            }
            $graph->connect($op->from, $op->to, $op->props);
        }
    }

    /**
     * Builds the change for a node or edge from the origin that is no longer in
     * the manifest.
     *
     * The change is an update that removes the origin, or a delete when the
     * origin was the last origin.
     *
     * @template P of Props\NodePropsInterface|Props\EdgePropsInterface
     * @template T
     *
     * @param P $before
     * @param \Closure(ChangeType, P, P): T $op
     *
     * @return T
     */
    private static function leave(Id\NodeId $origin, Props\NodePropsInterface|Props\EdgePropsInterface $before, \Closure $op): mixed
    {
        $left = array_filter($before->origins() ?? [], static fn (Id\NodeId $other): bool => $other !== $origin)
            |> array_values(...);

        return [] === $left ? $op(ChangeType::Delete, $before::of(), $before) : $op(ChangeType::Update, $before->withOrigins($left), $before);
    }

    /**
     * Builds the create or update for a node or edge of the origin.
     *
     * Returns null when the graph already has the wanted node or edge.
     *
     * @template P of Props\NodePropsInterface|Props\EdgePropsInterface
     *
     * @param P $props
     *   the wanted properties of the node or edge
     * @param P|null $before
     *   the current properties in the graph
     * @param \Closure(P, P): P $merge
     *   merges the properties from other origins with $props
     *
     * @return array{0: ChangeType, 1: P, 2: list<string>}|null
     *   the change type, the properties after the change, and the removed
     *   property names
     */
    private static function write(Id\NodeId $origin, Props\NodePropsInterface|Props\EdgePropsInterface $props, Props\NodePropsInterface|Props\EdgePropsInterface|null $before, \Closure $merge): ?array
    {
        if (null === $before) {
            return [ChangeType::Create, $props->withOrigins([$origin]), []];
        }

        $origins = $before->origins();
        $after = Origins::sorted([...$origins ?? [], $origin]);
        // Only a node or edge with this origin as the only origin can lose
        // properties. When the node or edge has other origins, or no origin,
        // the new properties are merged in.
        $own = null !== $origins && [$origin->value] === $after;
        $target = ($own ? $props : $merge($before->without(Origins::PROP), $props))->withOrigins($after);
        if ($target->equals($before)) {
            return null;
        }
        $removes = $own
            ? array_diff_key($before->toArray(), $target->toArray())
                |> array_keys(...)
                |> (static fn (array $keys): array => array_map(strval(...), $keys))
            : [];

        return [ChangeType::Update, $target, $removes];
    }

    /**
     * Rewrites a node with only $props.
     *
     * First reads the node edges. Then deletes the node (and the edges), writes
     * the node, and connects the edges again.
     */
    private static function rewriteNode(GraphStoreInterface $graph, Id\NodeId $id, Props\NodePropsInterface $props): void
    {
        $edges = [$graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $id,
            direction: Traversal\Direction::Out,
        )), $graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $id,
            direction: Traversal\Direction::In,
        ))];
        $graph->deleteNode($id);
        $graph->upsertNode($id, $props);
        foreach ($edges as $read) {
            foreach ($read as $edge => $edgeProps) {
                $graph->connect($edge->from->id(), $edge->to->id(), $edgeProps);
            }
        }
    }
}
