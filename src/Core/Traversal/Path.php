<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Traversal;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * A path found by a search.
 *
 * Each node has properties. Edge i goes from node i to node i+1, and has properties.
 *
 * Only cheapestPaths() sets `weight` and `cost`.
 *
 * @phpstan-import-type NodeArray from Node\NodeWithProps
 * @phpstan-import-type EdgeArray from Edge\EdgeWithProps
 */
final readonly class Path implements \JsonSerializable
{
    /**
     * @param list<Node\NodeWithProps> $nodes
     *   each node with properties, in order
     * @param list<Edge\EdgeWithProps> $edges
     *   each edge with properties, in order
     * @param string|null $connection
     *   the connection name where the path was found, if known
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public int|float|null $weight = null,
        public int|float|null $cost = null,
        public ?string $connection = null,
    ) {
    }

    /**
     * Returns a copy of the path with the connection name.
     */
    #[\NoDiscard]
    public function withConnection(?string $connection): self
    {
        return clone($this, ['connection' => $connection]);
    }

    /**
     * @return int<0, max>
     */
    public function hops(): int
    {
        return count($this->edges);
    }

    /**
     * @return list<Id\NodeId>
     */
    public function ids(): array
    {
        return array_map(static fn (Node\NodeWithProps $n): Id\NodeId => $n->node->id(), $this->nodes);
    }

    /**
     * Each node as properties plus `id`, and each edge as properties plus `from` and `to`.
     *
     * @return array{hops: int<0, max>, weight?: int|float, cost?: int|float, nodes: list<NodeArray>, edges: list<EdgeArray>}
     */
    public function jsonSerialize(): array
    {
        return array_filter(
            [
                'hops' => $this->hops(),
                'weight' => $this->weight,
                'cost' => $this->cost,
                'nodes' => self::nodesToArray($this->nodes),
                'edges' => self::edgesToArray($this->edges),
            ],
            static fn (mixed $v): bool => null !== $v,
        );
    }

    /**
     * @param list<Node\NodeWithProps> $nodes
     *
     * @return list<NodeArray>
     *   the properties of each node, plus `id`
     */
    public static function nodesToArray(array $nodes): array
    {
        return array_map(static fn (Node\NodeWithProps $n): array => $n->toArray(), $nodes);
    }

    /**
     * @param list<Edge\EdgeWithProps> $edges
     *
     * @return list<EdgeArray>
     *   the properties of each edge, plus `from` and `to`
     */
    public static function edgesToArray(array $edges): array
    {
        return array_map(static fn (Edge\EdgeWithProps $e): array => $e->toArray(), $edges);
    }
}
