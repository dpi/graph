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
use Dpi\Graph\Props;

/**
 * A loaded saved path: the path props, plus the current data of the path nodes and edges.
 *
 * - A node visited twice, appears twice in $nodes.
 * - An edge that no longer exists has one property, `missing: true`.
 *
 * @phpstan-import-type PropValue from Props\PropsInterface
 * @phpstan-import-type NodeArray from Node\NodeWithProps
 * @phpstan-import-type EdgeArray from Edge\EdgeWithProps
 */
final readonly class SavedPath implements \JsonSerializable
{
    /**
     * @param Props\Props $props
     *   the path props, without `id`
     * @param list<Node\NodeWithProps> $nodes
     *   each node with properties, in order
     * @param list<Edge\EdgeWithProps> $edges
     *   each edge with properties, in order
     * @param string|null $connection
     *   the connection name where the path was loaded from, if known
     */
    public function __construct(
        public Id\PathId $id,
        public Props\Props $props,
        public array $nodes,
        public array $edges,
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
     * @return list<Id\NodeId>
     *   the path node ids, in order
     */
    public function ids(): array
    {
        return array_map(static fn (Node\NodeWithProps $n): Id\NodeId => $n->node->id(), $this->nodes);
    }

    /**
     * The path props plus `id`. Each node is properties plus `id`, and each edge is properties plus `from` and `to`.
     *
     * @return array{path: array{id: string, ...<string, PropValue>}, nodes: list<NodeArray>, edges: list<EdgeArray>}
     */
    public function jsonSerialize(): array
    {
        $path = $this->props->toArray();
        $path['id'] = $this->id->value;

        return [
            'path' => $path,
            'nodes' => Path::nodesToArray($this->nodes),
            'edges' => Path::edgesToArray($this->edges),
        ];
    }
}
