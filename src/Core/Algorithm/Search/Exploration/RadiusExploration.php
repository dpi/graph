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
 * An exploration for adapters that read every node and edge within a radius in
 * one request, such as a recursive query. deepen() reads 4, 8, 16, ... hops
 * out, up to the maximum hops. A read that adds no node and no edge does not
 * stop deepen(): with a larger radius the search can find a longer path in the
 * same graph. An adapter that walks the unfiltered graph can read every node of
 * a long filtered path at a small radius.
 */
final class RadiusExploration extends AbstractExploration
{
    private const FIRST_RADIUS = 4;

    private ?Algorithm\Search\Graph\CompactGraph $graph = null;
    private int $hops = -1;

    /**
     * @param positive-int $maxHops
     * @param \Closure(int): Algorithm\Search\Graph\CompactGraph $load
     *   reads the nodes and edges within the radius that the search can use
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): Algorithm\Search\Route\RouteData $routeData
     */
    public function __construct(
        private readonly int $maxHops,
        private readonly \Closure $load,
        \Closure $routeData,
    ) {
        parent::__construct($routeData);
    }

    public function graph(): Algorithm\Search\Graph\CompactGraph
    {
        return $this->graph ??= new Algorithm\Search\Graph\CompactGraph();
    }

    public function hops(): int
    {
        return max(0, $this->hops);
    }

    public function deepen(): bool
    {
        if ($this->hops >= $this->maxHops) {
            return false;
        }
        $this->read(-1 === $this->hops ? min(self::FIRST_RADIUS, $this->maxHops) : min($this->hops * 2, $this->maxHops));

        // Without the start node there is nothing to search.
        return $this->graph()->nodeCount() > 0;
    }

    public function reachAll(): void
    {
        if ($this->hops < $this->maxHops) {
            $this->read($this->maxHops);
        }
    }

    private function read(int $radius): void
    {
        $this->graph = ($this->load)($radius);
        $this->hops = $radius;
    }
}
