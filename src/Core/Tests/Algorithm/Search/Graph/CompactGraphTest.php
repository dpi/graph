<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Graph;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Safe\unserialize;

#[CoversClass(Algorithm\Search\Graph\CompactGraph::class)]
final class CompactGraphTest extends TestCase
{
    public function testEmptyGraph(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();

        self::assertSame(0, $graph->nodeCount());
        self::assertSame(0, $graph->edgeCount());
    }

    public function testAddEdgeMissingNode(): void
    {
        $graph = self::graph('a', 'b');
        $graph->addEdge('id:a', 'id:b');
        $graph->addEdge('id:a', 'id:gone');
        $graph->addEdge('id:gone', 'id:b');

        self::assertSame(2, $graph->nodeCount());
        self::assertSame(1, $graph->edgeCount());
    }

    public function testAddEdgeOf(): void
    {
        $graph = self::graph('a', 'b');
        $filter = new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]);

        self::assertTrue($graph->addEdgeOf('id:a', 'id:b', ['open' => true, 'km' => 2], 'km', null, $filter));
        self::assertFalse($graph->addEdgeOf('id:b', 'id:a', ['open' => false, 'km' => 2], 'km', null, $filter));
        self::assertSame(1, $graph->edgeCount());
        self::assertSame([2.0], self::weights($graph->cheapestPaths('id:a', 'id:b', 5, 5, false, null)));
    }

    public function testAddEdgeOfNoWeightProp(): void
    {
        $graph = self::graph('a', 'b');

        self::assertTrue($graph->addEdgeOf('id:a', 'id:b', [], null, null, new Filter\PathFilter()));
        self::assertSame(1, $graph->edgeCount());
    }

    /**
     * @return iterable<string, array{array<string,mixed>}>
     */
    public static function unusableWeights(): iterable
    {
        yield 'missing' => [[]];
        yield 'null' => [['km' => null]];
        yield 'negative' => [['km' => -1]];
        yield 'a string' => [['km' => '2']];
        yield 'not a number' => [['km' => \NAN]];
    }

    /**
     * @param array<string,mixed> $props
     */
    #[DataProvider('unusableWeights')]
    public function testAddEdgeOfInvalidWeight(array $props): void
    {
        $graph = self::graph('a', 'b');

        self::assertFalse($graph->addEdgeOf('id:a', 'id:b', $props, 'km', null, new Filter\PathFilter()));
        self::assertSame(0, $graph->edgeCount());
    }

    public function testAddEdgeOfNoCost(): void
    {
        $graph = self::graph('a', 'b');

        self::assertFalse($graph->addEdgeOf('id:a', 'id:b', ['km' => 1], 'km', 'toll', new Filter\PathFilter()));
        self::assertTrue($graph->addEdgeOf('id:a', 'id:b', ['km' => 1, 'toll' => 0], 'km', 'toll', new Filter\PathFilter()));
        self::assertSame(1, $graph->edgeCount());
    }

    public function testAddEdgeOfIntWeight(): void
    {
        $graph = self::graph('a', 'b');
        $graph->addEdgeOf('id:a', 'id:b', ['km' => 3, 'toll' => 2], 'km', 'toll', new Filter\PathFilter());

        $paths = $graph->cheapestPaths('id:a', 'id:b', 1, 1, true, null);
        self::assertSame(3.0, $paths[0]->weight);
        self::assertSame(2.0, $paths[0]->cost);
    }

    public function testAddEdgeOfZeroWeight(): void
    {
        $graph = self::graph('a', 'b');

        self::assertTrue($graph->addEdgeOf('id:a', 'id:b', ['km' => 0], 'km', null, new Filter\PathFilter()));
    }

    public function testFewestHops(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        self::edges($graph, ['a', 'b'], ['b', 'c'], ['c', 'd'], ['a', 'd']);

        self::assertSame(['id:a', 'id:d'], $graph->fewestHops('id:a', 'id:d', 5)?->ids);
    }

    public function testFewestHopsNoWeight(): void
    {
        $graph = self::graph('a', 'b');
        $graph->addEdge('id:a', 'id:b', 4.0);

        $route = $graph->fewestHops('id:a', 'id:b', 1);
        self::assertNull($route?->weight);
        self::assertNull($route?->cost);
    }

    public function testFewestHopsDirection(): void
    {
        $graph = self::graph('a', 'b');
        self::edges($graph, ['a', 'b']);

        self::assertNull($graph->fewestHops('id:b', 'id:a', 5));
    }

    public function testFewestHopsMaxHops(): void
    {
        $graph = self::graph('a', 'b', 'c');
        self::edges($graph, ['a', 'b'], ['b', 'c']);

        self::assertNull($graph->fewestHops('id:a', 'id:c', 1));
        self::assertSame(['id:a', 'id:b', 'id:c'], $graph->fewestHops('id:a', 'id:c', 2)?->ids);
    }

    public function testFewestHopsUnknownNode(): void
    {
        $graph = self::graph('a');

        self::assertNull($graph->fewestHops('id:a', 'id:gone', 5));
        self::assertNull($graph->fewestHops('id:gone', 'id:a', 5));
    }

    public function testFewestHopsSelf(): void
    {
        $graph = self::graph('a');

        self::assertSame(['id:a'], $graph->fewestHops('id:a', 'id:a', 0)?->ids);
    }

    public function testFewestHopsTies(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        self::edges($graph, ['a', 'c'], ['a', 'b'], ['b', 'd'], ['c', 'd']);

        self::assertSame(['id:a', 'id:c', 'id:d'], $graph->fewestHops('id:a', 'id:d', 5)?->ids);
    }

    public function testFewestHopsStartOnly(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:s', startOnly: true);
        $graph->addNode('id:b');
        self::edges($graph, ['a', 's'], ['s', 'b']);

        self::assertNull($graph->fewestHops('id:a', 'id:b', 5), 'not through');
        self::assertNull($graph->fewestHops('id:a', 'id:s', 5), 'not to');
        self::assertNull($graph->fewestHops('id:s', 'id:s', 5), 'not to itself');
        self::assertSame(['id:s', 'id:b'], $graph->fewestHops('id:s', 'id:b', 5)?->ids, 'but from');
    }

    public function testFewestHopsTerminals(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:t', terminal: true);
        $graph->addNode('id:b');
        self::edges($graph, ['a', 't'], ['t', 'b']);

        self::assertSame(['id:a', 'id:t', 'id:b'], $graph->fewestHops('id:a', 'id:b', 5)?->ids, 'terminals are for reachable()');
    }

    public function testFewestHopsCycles(): void
    {
        $graph = self::graph('a', 'b', 'c');
        self::edges($graph, ['a', 'b'], ['b', 'a'], ['b', 'b'], ['b', 'c']);

        self::assertSame(['id:a', 'id:b', 'id:c'], $graph->fewestHops('id:a', 'id:c', 5)?->ids);
    }

    public function testCheapestPaths(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        $graph->addEdge('id:a', 'id:d', 10.0);
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:d', 1.0);
        $graph->addEdge('id:a', 'id:c', 2.0);
        $graph->addEdge('id:c', 'id:d', 2.0);

        $paths = $graph->cheapestPaths('id:a', 'id:d', 5, 5, false, null);
        self::assertSame([['id:a', 'id:b', 'id:d'], ['id:a', 'id:c', 'id:d'], ['id:a', 'id:d']], self::ids($paths));
        self::assertSame([2.0, 4.0, 10.0], self::weights($paths));
        self::assertSame([null, null, null], array_map(static fn (Algorithm\Search\Route\Route $r): ?float => $r->cost, $paths));
    }

    public function testCheapestPathsLimit(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:c', 3.0);
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:c', 1.0);

        self::assertSame([['id:a', 'id:b', 'id:c']], self::ids($graph->cheapestPaths('id:a', 'id:c', 1, 5, false, null)));
    }

    public function testCheapestPathsTies(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        $graph->addEdge('id:a', 'id:c', 1.0);
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:d', 1.0);
        $graph->addEdge('id:c', 'id:d', 1.0);

        self::assertSame([['id:a', 'id:c', 'id:d'], ['id:a', 'id:b', 'id:d']], self::ids($graph->cheapestPaths('id:a', 'id:d', 5, 5, false, null)));
    }

    public function testCheapestPathsSimple(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:a', 0.0);
        $graph->addEdge('id:b', 'id:b', 0.0);
        $graph->addEdge('id:b', 'id:c', 1.0);

        self::assertSame([['id:a', 'id:b', 'id:c']], self::ids($graph->cheapestPaths('id:a', 'id:c', 5, 10, false, null)));
    }

    public function testCheapestPathsEnd(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:c', 1.0);
        $graph->addEdge('id:c', 'id:b', 1.0);

        self::assertSame([['id:a', 'id:b']], self::ids($graph->cheapestPaths('id:a', 'id:b', 5, 10, false, null)));
    }

    public function testCheapestPathsMaxHops(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:b', 1.0);
        $graph->addEdge('id:b', 'id:c', 1.0);
        $graph->addEdge('id:a', 'id:c', 5.0);

        self::assertSame([['id:a', 'id:c']], self::ids($graph->cheapestPaths('id:a', 'id:c', 5, 1, false, null)));
        self::assertCount(2, $graph->cheapestPaths('id:a', 'id:c', 5, 2, false, null));
        self::assertSame([], $graph->cheapestPaths('id:a', 'id:c', 5, 0, false, null));
    }

    public function testCheapestPathsCost(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:b', 1.0, 2.0);
        $graph->addEdge('id:b', 'id:c', 1.0, 3.0);

        $paths = $graph->cheapestPaths('id:a', 'id:c', 5, 5, true, null);
        self::assertSame(5.0, $paths[0]->cost);
        self::assertSame(2.0, $paths[0]->weight);
    }

    public function testCheapestPathsMaxCost(): void
    {
        $graph = self::graph('a', 'b', 'c');
        $graph->addEdge('id:a', 'id:c', 1.0, 10.0);
        $graph->addEdge('id:a', 'id:b', 2.0, 1.0);
        $graph->addEdge('id:b', 'id:c', 2.0, 1.0);

        self::assertSame([['id:a', 'id:b', 'id:c']], self::ids($graph->cheapestPaths('id:a', 'id:c', 5, 5, true, 2)));
        self::assertCount(2, $graph->cheapestPaths('id:a', 'id:c', 5, 5, true, 10), 'a cost equal to the maximum is kept');
    }

    public function testCheapestPathsUnknownNode(): void
    {
        $graph = self::graph('a', 'b');
        $graph->addEdge('id:a', 'id:b', 1.0);

        self::assertSame([], $graph->cheapestPaths('id:a', 'id:gone', 5, 5, false, null));
        self::assertSame([], $graph->cheapestPaths('id:gone', 'id:b', 5, 5, false, null));
        self::assertSame([], $graph->cheapestPaths('id:a', 'id:a', 5, 5, false, null));
        self::assertSame([], $graph->cheapestPaths('id:b', 'id:a', 5, 5, false, null));
    }

    public function testCheapestPathsStartOnly(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:s', startOnly: true);
        $graph->addNode('id:b');
        $graph->addEdge('id:a', 'id:s', 1.0);
        $graph->addEdge('id:s', 'id:b', 1.0);

        self::assertSame([], $graph->cheapestPaths('id:a', 'id:b', 5, 5, false, null));
        self::assertSame([], $graph->cheapestPaths('id:a', 'id:s', 5, 5, false, null));
        self::assertSame([['id:s', 'id:b']], self::ids($graph->cheapestPaths('id:s', 'id:b', 5, 5, false, null)));
    }

    public function testReachable(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        self::edges($graph, ['a', 'c'], ['c', 'd'], ['a', 'b'], ['d', 'a']);

        self::assertSame([
            ['id' => 'id:b', 'hops' => 1, 'via' => 'id:a'],
            ['id' => 'id:c', 'hops' => 1, 'via' => 'id:a'],
            ['id' => 'id:d', 'hops' => 2, 'via' => 'id:c'],
        ], $graph->reachable('id:a', 5), 'without the start');
    }

    public function testReachableVia(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        // id:c reaches id:d first.
        self::edges($graph, ['a', 'c'], ['a', 'b'], ['c', 'd'], ['b', 'd']);

        self::assertSame('id:b', $graph->reachable('id:a', 5)[2]['via']);
    }

    public function testReachableViaDistance(): void
    {
        $graph = self::graph('a', 'b', 'c', 'd');
        // id:c is one hop further than id:b, both have an edge to id:d.
        self::edges($graph, ['a', 'd'], ['a', 'b'], ['b', 'c'], ['c', 'd'], ['b', 'd']);

        self::assertSame(['id' => 'id:d', 'hops' => 1, 'via' => 'id:a'], $graph->reachable('id:a', 5)[1]);
    }

    public function testReachableMaxHops(): void
    {
        $graph = self::graph('a', 'b', 'c');
        self::edges($graph, ['a', 'b'], ['b', 'c']);

        self::assertSame(['id:b'], array_column($graph->reachable('id:a', 1), 'id'));
        self::assertSame([], $graph->reachable('id:a', 0));
    }

    public function testReachableUnknownNode(): void
    {
        self::assertSame([], self::graph('a')->reachable('id:gone', 5));
    }

    public function testReachableTerminals(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:t', terminal: true);
        $graph->addNode('id:b');
        self::edges($graph, ['a', 't'], ['t', 'b']);

        self::assertSame(['id:t'], array_column($graph->reachable('id:a', 5), 'id'));
        self::assertSame(['id:b'], array_column($graph->reachable('id:t', 5), 'id'), 'except the start');
    }

    public function testReachableStartOnly(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:s', startOnly: true);
        $graph->addNode('id:b');
        self::edges($graph, ['a', 's'], ['s', 'b'], ['b', 's']);

        self::assertSame([], $graph->reachable('id:a', 5));
        self::assertSame(['id:b'], array_column($graph->reachable('id:s', 5), 'id'));
    }

    public function testSerialize(): void
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        $graph->addNode('id:a');
        $graph->addNode('id:s', startOnly: true);
        $graph->addNode('id:t', terminal: true);
        $graph->addNode('id:b');
        $graph->addEdge('id:a', 'id:t', 1.0, 2.0);
        $graph->addEdge('id:t', 'id:b', 1.0, 2.0);
        $graph->addEdge('id:a', 'id:s', 1.0, 2.0);

        $copy = unserialize(serialize($graph));
        self::assertInstanceOf(Algorithm\Search\Graph\CompactGraph::class, $copy);
        self::assertSame($graph->nodeCount(), $copy->nodeCount());
        self::assertSame($graph->edgeCount(), $copy->edgeCount());
        self::assertEquals($graph->cheapestPaths('id:a', 'id:b', 5, 5, true, null), $copy->cheapestPaths('id:a', 'id:b', 5, 5, true, null));
        self::assertSame($graph->reachable('id:a', 5), $copy->reachable('id:a', 5));
        self::assertNull($copy->fewestHops('id:a', 'id:s', 5));
    }

    private static function graph(string ...$ids): Algorithm\Search\Graph\CompactGraph
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        foreach ($ids as $id) {
            $graph->addNode("id:{$id}");
        }

        return $graph;
    }

    /**
     * @param array{0: string, 1: string} ...$edges
     */
    private static function edges(Algorithm\Search\Graph\CompactGraph $graph, array ...$edges): void
    {
        foreach ($edges as [$from, $to]) {
            $graph->addEdge("id:{$from}", "id:{$to}");
        }
    }

    /**
     * @param list<Algorithm\Search\Route\Route> $routes
     *
     * @return list<list<string>>
     */
    private static function ids(array $routes): array
    {
        return array_map(static fn (Algorithm\Search\Route\Route $r): array => $r->ids, $routes);
    }

    /**
     * @param list<Algorithm\Search\Route\Route> $routes
     *
     * @return list<float|null>
     */
    private static function weights(array $routes): array
    {
        return array_map(static fn (Algorithm\Search\Route\Route $r): ?float => $r->weight, $routes);
    }
}
