<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

/**
 * Limits the parts of the graph that a path query can use. Every edge must pass
 * every edge condition, and every node (including both ends) must pass every
 * node condition. Node conditions can also test `id`.
 *
 * With $exemptStart, the start node does not have to pass the node conditions.
 */
final readonly class PathFilter
{
    /**
     * @param list<Condition> $edges
     * @param list<Condition> $nodes
     */
    public function __construct(
        public array $edges = [],
        public array $nodes = [],
        public bool $exemptStart = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->edges && [] === $this->nodes;
    }

    /**
     * @param array<string,mixed> $props
     */
    public function edgeMatches(array $props): bool
    {
        return Condition::all($this->edges, $props);
    }

    /**
     * @param array<string,mixed> $props
     */
    public function nodeMatches(array $props): bool
    {
        return Condition::all($this->nodes, $props);
    }
}
