<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Operations;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bench;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;

final class PathQueryOperations extends StoreOperations
{
    private Filter\PathFilter $passable;

    public function open(GraphStoreInterface $graph, int $nodes): void
    {
        parent::open($graph, $nodes);
        $this->passable = new Filter\PathFilter(
            edges: [Filter\Condition::eq('open', true), Filter\Condition::ne('toll', true)],
            nodes: [Filter\Condition::ne('closed', true)],
        );
    }

    public function fewestHops(): void
    {
        $pair = $this->pair();
        $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: $pair->from,
            to: $pair->to,
            maxHops: 20,
        ));
    }

    public function fewestHopsFiltered(): void
    {
        $pair = $this->pair();
        $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: $pair->from,
            to: $pair->to,
            maxHops: 20,
            filter: $this->passable,
        ));
    }

    public function cheapest(): void
    {
        $pair = $this->pair();
        $this->graph->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $pair->from,
            to: $pair->to,
            weightProp: 'distanceKm',
            maxHops: self::MAX_HOPS,
        ));
    }

    public function cheapestCapped(): void
    {
        $pair = $this->pair();
        $this->graph->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $pair->from,
            to: $pair->to,
            weightProp: 'distanceKm',
            costCap: new Algorithm\CheapestPaths\CostCap(prop: 'minutes', max: self::HOPS * 40),
            maxHops: self::MAX_HOPS,
        ));
    }

    public function cheapestFiltered(): void
    {
        $pair = $this->pair();
        $this->graph->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $pair->from,
            to: $pair->to,
            weightProp: 'distanceKm',
            maxHops: self::MAX_HOPS,
            filter: $this->passable,
        ));
    }

    public function reachable(): void
    {
        $a = $this->pair()->from;
        $this->graph->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: $a,
            maxHops: 3,
        ));
    }

    public function reachableFiltered(): void
    {
        $a = $this->pair()->from;
        $this->graph->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: $a,
            maxHops: 3,
            filter: $this->passable,
        ));
    }

    public function loadPath(): void
    {
        $this->graph->loadPath(Id\PathId::of(Bench\Stores::SAVED_PATH));
    }
}
