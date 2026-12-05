<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Exploration;

use Dpi\Graph\Algorithm;

/**
 * An exploration of a graph that is already fully read, such as a graph in
 * memory or in a cache. There is nothing more to read, so a search runs once,
 * at the maximum hops.
 */
final class WholeGraphExploration extends AbstractExploration
{
    private int $hops = -1;

    /**
     * @param positive-int $maxHops
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): Algorithm\Search\Route\RouteData $routeData
     */
    public function __construct(
        private readonly int $maxHops,
        private readonly Algorithm\Search\Graph\CompactGraph $graph,
        \Closure $routeData,
    ) {
        parent::__construct($routeData);
    }

    public function graph(): Algorithm\Search\Graph\CompactGraph
    {
        return $this->graph;
    }

    public function hops(): int
    {
        return max(0, $this->hops);
    }

    public function deepen(): bool
    {
        if (-1 !== $this->hops) {
            return false;
        }
        $this->hops = $this->maxHops;

        return true;
    }

    public function reachAll(): void
    {
        $this->hops = $this->maxHops;
    }
}
