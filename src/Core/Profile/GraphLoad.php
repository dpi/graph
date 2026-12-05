<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Profile;

/**
 * The cost of reading the graph for a path query
 * (LoadReporterInterface::lastLoad()): the load time, the amount of the graph
 * read, and whether the cache was used.
 */
final readonly class GraphLoad
{
    /**
     * @param float $ms
     *   milliseconds spent reading the graph
     * @param int<0, max> $nodes
     *   the number of nodes read
     * @param int<0, max> $edges
     *   the number of edges read
     * @param CacheStatus $cache
     *   whether the graph came from the adapter cache
     */
    public function __construct(
        public float $ms,
        public int $nodes,
        public int $edges,
        public CacheStatus $cache = CacheStatus::Disabled,
    ) {
    }
}
