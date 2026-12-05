<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

use Dpi\Graph\Id;

/**
 * Node properties, as the store accepts and returns node properties. Node props
 * never contain the qualified id property (NodeProps::RESERVED). Whether node
 * props can contain `id` depends on the store id property, so the store checks
 * `id`, not the props class.
 *
 * NodeProps is the default class. A source can write a custom class with
 * NodePropsTrait.
 */
interface NodePropsInterface extends PropsInterface
{
    /**
     * The source nodes of this node (see Origins), sorted. Null when the props
     * have no origins.
     *
     * @return list<Id\NodeId>|null
     */
    public function origins(): ?array;

    /**
     * Whether $origin is a source node of this node (see Origins).
     */
    public function hasOrigin(Id\NodeId $origin): bool;

    /**
     * Returns a copy with $origins as the origins (see Origins), sorted,
     * without duplicates.
     *
     * @param iterable<Id\NodeId|string> $origins
     */
    #[\NoDiscard]
    public function withOrigins(iterable $origins): static;
}
