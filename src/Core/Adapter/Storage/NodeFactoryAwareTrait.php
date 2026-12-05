<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Query\NodeQuery;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * Implements NodeFactoryAwareInterface.
 *
 * The adapter uses NodeFactory until another factory is set.
 * After the node factory builds a node, the props factory (PropsFactoryAwareTrait)
 * sets the class of the node props.
 *
 * @phpstan-require-implements Adapter\Storage\NodeFactoryAwareInterface
 */
trait NodeFactoryAwareTrait
{
    private ?Node\NodeFactoryInterface $nodeFactory = null;

    final public function setNodeFactory(Node\NodeFactoryInterface $nodeFactory): void
    {
        $this->nodeFactory = $nodeFactory;
    }

    final protected function nodeFactory(): Node\NodeFactoryInterface
    {
        return $this->nodeFactory ??= new Node\NodeFactory();
    }

    abstract protected function storageIds(): StorageIds;

    abstract protected function propsFactory(): Props\PropsFactoryInterface;

    /**
     * Builds a node from the stored id and properties.
     *
     * The node factory builds the node object, and the props factory sets the props class.
     *
     * - $id is a qualified id (see StorageIds).
     * - With $class, the node is validated to be an instance of $class (NodeQuery::$class),
     *   otherwise an exception is thrown.
     *
     * @template T of Node\NodeInterface
     *
     * @param array<mixed> $props
     * @param class-string<T>|null $class
     *   the required node class, or null for any class
     *
     * @return Node\NodeWithProps<T>
     *
     * @throws \UnexpectedValueException
     *   when the node factory builds a node that is not an instance of $class
     */
    final protected function nodeOf(string $id, array $props, ?string $class = null): Node\NodeWithProps
    {
        $node = $this->nodeFactory()->create(id: $this->storageIds()->id($id), props: Props\NodeProps::of($props));
        if (null !== $class && !$node->node instanceof $class) {
            throw new \UnexpectedValueException(sprintf('Node "%s" is a %s, not a %s: the node factory has no %s for the node', $node->node->id(), $node->node::class, $class, $class));
        }

        return $node->withProps(props: $this->propsFactory()->createNodeProps(node: $node->node, props: $node->props));
    }

    /**
     * Copies the node factory to another adapter instance, such as the instance
     * from withNamespace().
     *
     * @template T of self
     *
     * @param T $adapter
     *
     * @return T
     */
    final protected function keepNodeFactory(self $adapter): self
    {
        $adapter->nodeFactory = $this->nodeFactory;

        return $adapter;
    }
}
