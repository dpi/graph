<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Traversal;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * The result of Reachable::find().
 *
 * Each reached node with properties, sorted by hops, then by id.
 *
 * For each reached node, the result also has the number of hops from the start, and the previous node (`via`). Reads
 * accept a node object or a NodeId.
 *
 * @phpstan-type Step array{hops: int, via: Id\NodeId}
 *
 * @implements \IteratorAggregate<Node\NodeInterface, Props\NodePropsInterface>
 */
final readonly class ReachableResult implements \IteratorAggregate, \Countable
{
    /**
     * @param Node\Nodes $nodes
     *   the reached nodes with properties, in order
     * @param Id\IdMap<Id\NodeId, Step> $steps
     *   keyed by node id
     * @param string|null $connection
     *   the searched connection name, if known
     */
    private function __construct(
        private Node\Nodes $nodes,
        private Id\IdMap $steps,
        public ?string $connection = null,
    ) {
    }

    #[\NoDiscard]
    public function withConnection(?string $connection): self
    {
        return clone($this, ['connection' => $connection]);
    }

    /**
     * Builds a result from the reached nodes, in order. The adapter node and props factories build each node.
     *
     * @param iterable<array{node: Node\NodeWithProps, hops: int, via: Id\NodeId}> $reached
     */
    public static function of(iterable $reached): self
    {
        $nodes = new Node\Nodes();
        /** @var Id\IdMap<Id\NodeId, Step> $steps */
        $steps = new Id\IdMap();
        foreach ($reached as $row) {
            $nodes[$row['node']->node] = $row['node']->props;
            $steps[$row['node']->node->id()] = ['hops' => $row['hops'], 'via' => $row['via']];
        }

        return new self(
            nodes: $nodes,
            steps: $steps,
        );
    }

    public function has(Node\NodeInterface|Id\NodeId $node): bool
    {
        return $this->nodes->has($node);
    }

    /**
     * The reached node object for the id, or null when the search did not reach the node.
     */
    public function node(Id\NodeId $id): ?Node\NodeInterface
    {
        return $this->nodes->node($id);
    }

    /**
     * @throws \OutOfBoundsException
     *   when the node was not reached
     */
    public function props(Node\NodeInterface|Id\NodeId $node): Props\NodePropsInterface
    {
        return $this->nodes[$node];
    }

    /**
     * The fewest hops from the start node to $node.
     *
     * @throws \OutOfBoundsException
     *   when the node was not reached
     */
    public function hops(Node\NodeInterface|Id\NodeId $node): int
    {
        return $this->step($node)['hops'];
    }

    /**
     * The id of the previous node before $node, one hop closer to the start. For a node one hop away, `via` is the
     * start node.
     *
     * @throws \OutOfBoundsException
     *   when the node was not reached
     */
    public function via(Node\NodeInterface|Id\NodeId $node): Id\NodeId
    {
        return $this->step($node)['via'];
    }

    /**
     * The reached nodes with properties.
     */
    public function nodes(): Node\Nodes
    {
        return clone $this->nodes;
    }

    /**
     * @return list<Id\NodeId>
     *   in order
     */
    public function ids(): array
    {
        return $this->nodes->ids();
    }

    /**
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     */
    public function getIterator(): \Generator
    {
        yield from $this->nodes;
    }

    public function count(): int
    {
        return count($this->nodes);
    }

    /**
     * @return Step
     */
    private function step(Node\NodeInterface|Id\NodeId $node): array
    {
        $id = $node instanceof Node\NodeInterface ? $node->id() : $node;

        return $this->steps->get($id) ?? throw new \OutOfBoundsException(sprintf('No node "%s"', $id));
    }
}
