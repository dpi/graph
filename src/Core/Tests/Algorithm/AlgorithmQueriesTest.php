<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use PHPUnit\Framework\TestCase;

/**
 * The rules that a query checks before reaching the adapter, so every adapter
 * behaves the same.
 */
final class AlgorithmQueriesTest extends TestCase
{
    public function testHopLimits(): void
    {
        [$a, $b] = [Id\NodeId::of('A'), Id\NodeId::of('B')];

        self::assertSame(1, new Algorithm\FewestHops\FewestHopsQuery(
            from: $a,
            to: $b,
            maxHops: 0,
        )->maxHops);
        self::assertSame(Algorithm\FewestHops\FewestHopsQuery::MAX_HOPS, new Algorithm\FewestHops\FewestHopsQuery(
            from: $a,
            to: $b,
            maxHops: 10_000,
        )->maxHops);
        self::assertSame(Algorithm\Reachable\ReachableQuery::MAX_HOPS, new Algorithm\Reachable\ReachableQuery(
            from: $a,
            maxHops: 10_000,
        )->maxHops);

        $cheapest = new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $a,
            to: $b,
            weightProp: 'w',
            limit: 10_000,
            maxHops: 10_000,
        );
        self::assertSame(Algorithm\CheapestPaths\CheapestPathsQuery::MAX_HOPS, $cheapest->maxHops);
        self::assertSame(Algorithm\CheapestPaths\CheapestPathsQuery::MAX_LIMIT, $cheapest->limit);
        self::assertSame(1, new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $a,
            to: $b,
            weightProp: 'w',
            limit: -5,
        )->limit);
    }

    public function testEmptyFilter(): void
    {
        [$a, $b] = [Id\NodeId::of('A'), Id\NodeId::of('B')];
        self::assertNull(new Algorithm\FewestHops\FewestHopsQuery(
            from: $a,
            to: $b,
            filter: new Filter\PathFilter(),
        )->filter);
        self::assertNull(new Algorithm\Reachable\ReachableQuery(
            from: $a,
            filter: new Filter\PathFilter(),
        )->filter);
        self::assertNull(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: $a,
            to: $b,
            weightProp: 'w',
            filter: new Filter\PathFilter(),
        )->filter);

        $filter = new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]);
        self::assertSame($filter, new Algorithm\FewestHops\FewestHopsQuery(
            from: $a,
            to: $b,
            filter: $filter,
        )->filter);
    }

    public function testInvalidPropertyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Algorithm\CheapestPaths\CostCap(prop: 'c c', max: 5);
    }

    public function testInvalidWeight(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('A'),
            to: Id\NodeId::of('B'),
            weightProp: 'w`) //',
        );
    }

    public function testNeighbours(): void
    {
        self::assertSame([Id\NodeId::of('A')], new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('A'),
        )->ids);
        self::assertSame(Id\NodeId::list(['A', 'B']), new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::list(['A', 'B']),
        )->ids);
    }
}
