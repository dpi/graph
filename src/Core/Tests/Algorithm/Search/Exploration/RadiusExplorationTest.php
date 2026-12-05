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

#[CoversClass(Algorithm\Search\Exploration\RadiusExploration::class)]
final class RadiusExplorationTest extends TestCase
{
    /**
     * @var list<int>
     *   the radius of each load
     */
    private array $loads = [];

    public function testInitialGraph(): void
    {
        $exploration = $this->exploration(8, self::chain(...));

        self::assertSame(0, $exploration->graph()->nodeCount());
        self::assertSame($exploration->graph(), $exploration->graph(), 'the same empty graph');
        self::assertSame(0, $exploration->hops());
        self::assertSame([], $this->loads);
    }

    public function testDeepen(): void
    {
        $exploration = $this->exploration(20, self::chain(...));

        self::assertTrue($exploration->deepen());
        self::assertSame(4, $exploration->hops());
        self::assertSame(5, $exploration->graph()->nodeCount());
        self::assertTrue($exploration->deepen());
        self::assertSame(8, $exploration->hops());
        self::assertTrue($exploration->deepen());
        self::assertSame(16, $exploration->hops());
        self::assertTrue($exploration->deepen());
        self::assertSame(20, $exploration->hops());
        self::assertFalse($exploration->deepen(), 'the maximum hops are read');
        self::assertSame([4, 8, 16, 20], $this->loads);
    }

    public function testInitialRadius(): void
    {
        $exploration = $this->exploration(2, self::chain(...));

        self::assertTrue($exploration->deepen());
        self::assertSame(2, $exploration->hops());
        self::assertFalse($exploration->deepen());
        self::assertSame([2], $this->loads);
    }

    public function testDeepenNoChange(): void
    {
        $exploration = $this->exploration(20, static fn (int $radius): Algorithm\Search\Graph\CompactGraph => self::chain(min($radius, 3)));

        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen(), 'the search runs again with more hops');
        self::assertSame(8, $exploration->hops());
    }

    public function testDeepenMissingStart(): void
    {
        $exploration = $this->exploration(20, static fn (): Algorithm\Search\Graph\CompactGraph => new Algorithm\Search\Graph\CompactGraph());

        self::assertFalse($exploration->deepen());
        self::assertSame(4, $exploration->hops());
    }

    /**
     * Regression: an adapter that walks the unfiltered graph can read every
     * node of a 6-hop path at radius 4. The read at radius 8 adds nothing, and
     * deepen() returned false, so a search never ran with more than 4 hops.
     */
    public function testLongPath(): void
    {
        $exploration = $this->exploration(10, static fn (): Algorithm\Search\Graph\CompactGraph => self::chain(6));

        $route = null;
        // The loop of BreadthFirstFewestHops.
        while (null === $route && $exploration->deepen()) {
            $route = $exploration->graph()->fewestHops('id:0', 'id:6', $exploration->hops());
        }

        self::assertSame(['id:0', 'id:1', 'id:2', 'id:3', 'id:4', 'id:5', 'id:6'], $route?->ids);
        self::assertSame([4, 8], $this->loads);
    }

    public function testReadReplacesGraph(): void
    {
        $exploration = $this->exploration(20, self::chain(...));
        $exploration->deepen();
        $first = $exploration->graph();
        $exploration->deepen();

        self::assertNotSame($first, $exploration->graph());
        self::assertSame(9, $exploration->graph()->nodeCount());
    }

    public function testReachAll(): void
    {
        $exploration = $this->exploration(20, self::chain(...));
        $exploration->reachAll();

        self::assertSame(20, $exploration->hops());
        self::assertSame(21, $exploration->graph()->nodeCount());
        $exploration->reachAll();
        self::assertFalse($exploration->deepen());
        self::assertSame([20], $this->loads);
    }

    public function testReachAllAfterDeepen(): void
    {
        $exploration = $this->exploration(20, self::chain(...));
        $exploration->deepen();
        $exploration->reachAll();

        self::assertSame(20, $exploration->hops());
        self::assertSame([4, 20], $this->loads);
    }

    public function testRouteData(): void
    {
        $data = new Algorithm\Search\Route\RouteData();
        $calls = [];
        $exploration = new Algorithm\Search\Exploration\RadiusExploration(
            maxHops: 1,
            load: self::chain(...),
            routeData: static function (array $ids, array $edges) use ($data, &$calls): Algorithm\Search\Route\RouteData {
                $calls[] = [$ids, $edges];

                return $data;
            },
        );

        self::assertSame($data, $exploration->routeData(['id:a', 'id:b'], [['id:a', 'id:b']]));
        self::assertSame([[['id:a', 'id:b'], [['id:a', 'id:b']]]], $calls);
    }

    /**
     * @param positive-int $maxHops
     * @param \Closure(int): Algorithm\Search\Graph\CompactGraph $load
     */
    private function exploration(int $maxHops, \Closure $load): Algorithm\Search\Exploration\RadiusExploration
    {
        return new Algorithm\Search\Exploration\RadiusExploration(
            maxHops: $maxHops,
            load: function (int $radius) use ($load): Algorithm\Search\Graph\CompactGraph {
                $this->loads[] = $radius;

                return $load($radius);
            },
            routeData: static fn (): Algorithm\Search\Route\RouteData => new Algorithm\Search\Route\RouteData(),
        );
    }

    /**
     * A chain id:0 > id:1 > ... of $radius edges.
     */
    private static function chain(int $radius): Algorithm\Search\Graph\CompactGraph
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:0');
        for ($i = 1; $i <= $radius; $i++) {
            $graph->addNode("id:{$i}");
            $graph->addEdge('id:' . ($i - 1), "id:{$i}");
        }

        return $graph;
    }
}
