<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Exploration;

use Dpi\Graph\Algorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Exploration\WholeGraphExploration::class)]
final class WholeGraphExplorationTest extends TestCase
{
    public function testGraph(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $exploration = self::exploration(3, $graph);

        $exploration->reachAll();

        self::assertSame($graph, $exploration->graph());
    }

    public function testInitialHops(): void
    {
        self::assertSame(0, self::exploration(3)->hops());
    }

    public function testDeepen(): void
    {
        $exploration = self::exploration(3);

        self::assertTrue($exploration->deepen());
        self::assertSame(3, $exploration->hops());
        self::assertFalse($exploration->deepen());
        self::assertSame(3, $exploration->hops());
    }

    public function testReachAll(): void
    {
        $exploration = self::exploration(5);
        $exploration->reachAll();

        self::assertSame(5, $exploration->hops());
        self::assertFalse($exploration->deepen(), 'nothing more to read');
    }

    public function testReachAllAfterDeepen(): void
    {
        $exploration = self::exploration(2);
        $exploration->deepen();
        $exploration->reachAll();

        self::assertSame(2, $exploration->hops());
    }

    public function testRouteData(): void
    {
        $data = new Algorithm\Search\Route\RouteData();
        $calls = [];
        $exploration = new Algorithm\Search\Exploration\WholeGraphExploration(
            maxHops: 1,
            graph: new Algorithm\Search\Graph\CompactGraph(),
            routeData: static function (array $ids, array $edges) use ($data, &$calls): Algorithm\Search\Route\RouteData {
                $calls[] = [$ids, $edges];

                return $data;
            },
        );

        self::assertSame($data, $exploration->routeData(['id:a'], []));
        self::assertSame([[['id:a'], []]], $calls);
    }

    /**
     * @param positive-int $maxHops
     */
    private static function exploration(int $maxHops, ?Algorithm\Search\Graph\CompactGraph $graph = null): Algorithm\Search\Exploration\WholeGraphExploration
    {
        return new Algorithm\Search\Exploration\WholeGraphExploration(
            maxHops: $maxHops,
            graph: $graph ?? new Algorithm\Search\Graph\CompactGraph(),
            routeData: static fn (): Algorithm\Search\Route\RouteData => new Algorithm\Search\Route\RouteData(),
        );
    }
}
