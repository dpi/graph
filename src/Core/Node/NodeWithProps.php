<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Props;

/**
 * A node object with properties.
 *
 * @phpstan-import-type PropValue from Props\PropsInterface
 *
 * @phpstan-type NodeArray array{id: string, ...<string, PropValue>}
 *
 * @template-covariant T of NodeInterface = NodeInterface
 */
final readonly class NodeWithProps
{
    /**
     * @param T $node
     */
    public function __construct(
        public NodeInterface $node,
        public Props\NodePropsInterface $props,
    ) {
    }

    /**
     * Returns a new NodeWithProps with the same node but with different properties.
     */
    #[\NoDiscard]
    public function withProps(Props\NodePropsInterface $props): static
    {
        return new static($this->node, $props);
    }

    /**
     * The properties, with `id` added.
     *
     * @return NodeArray
     */
    public function toArray(): array
    {
        $values = $this->props->toArray();
        $values['id'] = $this->node->id()->value;

        return $values;
    }
}
