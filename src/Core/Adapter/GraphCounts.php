<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter;

/**
 * How many nodes and edges a graph has (GraphAdapterInterface::counts()).
 *
 * Each count runs only when first read, and the result is kept. A count can be slow (a query, or a pass over the
 * whole graph), and a caller may need only one count. A count shows the graph at the time of the first read, not at
 * the time GraphCounts was created. A failed count throws again on every read.
 */
final class GraphCounts
{
    /**
     * @var int<0, max>|null
     */
    private ?int $nodes = null;

    /**
     * @var int<0, max>|null
     */
    private ?int $edges = null;

    /**
     * @param \Closure(): int<0, max> $countNodes
     * @param \Closure(): int<0, max> $countEdges
     */
    private function __construct(
        private readonly \Closure $countNodes,
        private readonly \Closure $countEdges,
    ) {
    }

    /**
     * Creates GraphCounts that count when first read.
     *
     * @param \Closure(): int<0, max> $countNodes
     * @param \Closure(): int<0, max> $countEdges
     */
    public static function lazy(\Closure $countNodes, \Closure $countEdges): self
    {
        return new self(
            countNodes: $countNodes,
            countEdges: $countEdges,
        );
    }

    /**
     * Creates GraphCounts from known counts.
     *
     * @param int<0, max> $nodes
     * @param int<0, max> $edges
     */
    public static function of(int $nodes, int $edges): self
    {
        return new self(
            countNodes: static fn (): int => $nodes,
            countEdges: static fn (): int => $edges,
        );
    }

    /**
     * @return int<0, max>
     */
    public function nodes(): int
    {
        return $this->nodes ??= ($this->countNodes)();
    }

    /**
     * @return int<0, max>
     */
    public function edges(): int
    {
        return $this->edges ??= ($this->countEdges)();
    }
}
