<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A map of nodes to node properties, in insertion order.
 *
 * Write with `$map[$node] = $props`.
 * Read with `foreach ($map as $node => $props)`.
 *
 * @implements \ArrayAccess<NodeInterface|Id\NodeId, Props\NodePropsInterface>
 * @implements \IteratorAggregate<NodeInterface, Props\NodePropsInterface>
 *
 * @phpstan-import-type PropsArray from Props\PropsInterface
 */
final class Nodes implements \ArrayAccess, \IteratorAggregate, \Countable
{
    /**
     * @var Id\IdMap<Id\NodeId, NodeWithProps>
     */
    private Id\IdMap $entries;

    public function __construct()
    {
        $this->entries = new Id\IdMap();
    }

    public function __clone()
    {
        $this->entries = clone $this->entries;
    }

    /**
     * @param iterable<NodeInterface, Props\NodePropsInterface> $nodes
     */
    public static function of(iterable $nodes): self
    {
        $map = new self();
        foreach ($nodes as $node => $props) {
            $map[$node] = $props;
        }

        return $map;
    }

    /**
     * Builds a map of plain Nodes from an array of id => properties.
     *
     * @param array<int|string, array<mixed>|Props\NodePropsInterface> $props
     */
    public static function fromArray(array $props): self
    {
        $map = new self();
        foreach ($props as $id => $nodeProps) {
            $map[new Node(Id\NodeId::of($id))] = Props\NodeProps::of($nodeProps);
        }

        return $map;
    }

    public function has(NodeInterface|Id\NodeId $node): bool
    {
        return isset($this->entries[self::key($node)]);
    }

    /**
     * The stored node object for $id, or null when the id is not in the map.
     */
    public function node(Id\NodeId $id): ?NodeInterface
    {
        return $this->entries->get($id)?->node;
    }

    /**
     * @return list<NodeInterface>
     *   in order
     */
    public function nodes(): array
    {
        return array_map(static fn (NodeWithProps $entry): NodeInterface => $entry->node, $this->entries->values());
    }

    /**
     * @return list<Id\NodeId>
     *   in order
     */
    public function ids(): array
    {
        return $this->entries->keys();
    }

    /**
     * @return array<string, PropsArray>
     *   id => properties, in order
     */
    public function toArray(): array
    {
        $array = [];
        foreach ($this->entries as $id => $entry) {
            $array[$id->value] = $entry->props->toArray();
        }

        return $array;
    }

    /**
     * @param NodeInterface|Id\NodeId $offset
     */
    public function offsetExists(mixed $offset): bool
    {
        return $this->has($offset);
    }

    /**
     * @param NodeInterface|Id\NodeId $offset
     *
     * @throws \OutOfBoundsException
     *   when the node is not in the map
     */
    public function offsetGet(mixed $offset): Props\NodePropsInterface
    {
        $id = self::key($offset);

        return ($this->entries->get($id) ?? throw new \OutOfBoundsException(sprintf('No node "%s"', $id)))->props;
    }

    /**
     * Sets the node properties.
     *
     * @param NodeInterface|Id\NodeId|null $offset
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!$offset instanceof NodeInterface) {
            throw new \InvalidArgumentException('Nodes are set by NodeInterface, got ' . get_debug_type($offset));
        }
        $this->entries[$offset->id()] = new NodeWithProps($offset, $value);
    }

    /**
     * @param NodeInterface|Id\NodeId $offset
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->entries[self::key($offset)]);
    }

    /**
     * @return \Generator<NodeInterface, Props\NodePropsInterface>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->entries as $entry) {
            yield $entry->node => $entry->props;
        }
    }

    public function count(): int
    {
        return count($this->entries);
    }

    private static function key(mixed $node): Id\NodeId
    {
        return match (true) {
            $node instanceof NodeInterface => $node->id(),
            $node instanceof Id\NodeId => $node,
            default => throw new \InvalidArgumentException('Nodes are keyed by NodeInterface or NodeId, got ' . get_debug_type($node)),
        };
    }
}
