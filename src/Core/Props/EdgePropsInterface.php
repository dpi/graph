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
 * Edge properties.
 *
 * As the store accepts and returns edge properties.
 * The class decides which keys are reserved (reserved()).
 * EdgePropsTrait reserves `from` and `to` (EdgeProps::RESERVED), because the two nodes are the edge id (Edge).
 *
 * EdgeProps is the default class. A source can write a custom class with
 * EdgePropsTrait.
 */
interface EdgePropsInterface extends PropsInterface
{
    /**
     * The source nodes of the edge (see Origins), sorted.
     *
     * @return list<Id\NodeId>|null
     *   Null when the props have no origins
     */
    public function origins(): ?array;

    /**
     * Whether $origin is a source node of the edge (see Origins).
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

    /**
     * Reads the property as a weight or cost for a path search
     * (GraphStoreInterface::cheapestPaths()). Returns a non-negative number, or
     * null when the property is missing or is not a non-negative number. A
     * search by the property cannot use an edge that returns null.
     */
    public function weight(string $key): int|float|null;
}
