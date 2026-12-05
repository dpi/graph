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
use Dpi\Graph\Filter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type StepRow array{0: string, 1: string, 2: array<string,mixed>}
 */
#[CoversClass(Algorithm\Search\Exploration\FrontierExploration::class)]
final class FrontierExplorationTest extends TestCase
{
    /**
     * @var array<string, array<string,mixed>>
     *   node id => node properties
     */
    private array $nodes = [];

    /**
     * @var list<StepRow>
     */
    private array $edges = [];

    /**
     * @var list<list<string>>
     *   the frontier of each step read
     */
    private array $steps = [];

    /**
     * @var list<list<string>>
     *   the ids of each props read
     */
    private array $propReads = [];

    public function testInitialHops(): void
    {
        $this->givenNodes('id:a');
        $exploration = $this->exploration('id:a', 3);

        self::assertSame(0, $exploration->hops());
        self::assertSame(0, $exploration->graph()->nodeCount());
    }

    public function testFirstDeepen(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $exploration = $this->exploration('id:a', 3);

        self::assertTrue($exploration->deepen());
        self::assertSame(0, $exploration->hops());
        self::assertSame(1, $exploration->graph()->nodeCount());
        self::assertSame([], $this->steps);
    }

    public function testMissingStart(): void
    {
        $this->givenNodes('id:b');
        $exploration = $this->exploration('id:a', 3);

        self::assertFalse($exploration->deepen());
        self::assertFalse($exploration->deepen());
        self::assertSame(0, $exploration->hops());
        self::assertSame(0, $exploration->graph()->nodeCount());
        self::assertSame([], $this->steps);
    }

    public function testStartFilter(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $exploration = $this->exploration('id:a', 3, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::ne('id', 'a')])));

        self::assertFalse($exploration->deepen());
        self::assertFalse($exploration->deepen());
        self::assertSame(0, $exploration->graph()->nodeCount());
    }

    public function testExemptStart(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b'], ['id:b', 'id:a']);
        $exploration = $this->exploration('id:a', 3, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::ne('id', 'a')], exemptStart: true)));

        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen());
        $graph = $exploration->graph();
        self::assertSame(2, $graph->nodeCount());
        self::assertSame(['id:a', 'id:b'], $graph->fewestHops('id:a', 'id:b', 1)?->ids);
        self::assertNull($graph->fewestHops('id:b', 'id:a', 1), 'a path never enters a start-only node');
    }

    public function testStartProps(): void
    {
        $this->givenNodes('id:a');
        $exploration = $this->exploration('id:a', 3, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::eq('id', 'a')])));

        self::assertTrue($exploration->deepen());
        self::assertSame(1, $exploration->graph()->nodeCount());
    }

    public function testDeepen(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:b'], ['id:b', 'id:c'], ['id:c', 'id:d']);
        $exploration = $this->exploration('id:a', 5);

        $exploration->deepen();
        self::assertTrue($exploration->deepen());
        self::assertSame(1, $exploration->hops());
        self::assertSame(2, $exploration->graph()->nodeCount());
        self::assertSame(1, $exploration->graph()->edgeCount());
        self::assertTrue($exploration->deepen());
        self::assertSame(2, $exploration->hops());
        self::assertSame(3, $exploration->graph()->nodeCount());
        self::assertSame([['id:a'], ['id:b']], $this->steps);
    }

    public function testDeepenMaxHops(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:b'], ['id:b', 'id:c'], ['id:c', 'id:d']);
        $exploration = $this->exploration('id:a', 2);

        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen());
        self::assertFalse($exploration->deepen());
        self::assertSame(2, $exploration->hops());
        self::assertSame(3, $exploration->graph()->nodeCount());
        self::assertCount(2, $this->steps);
    }

    public function testDeepenEmptyFrontier(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $exploration = $this->exploration('id:a', 10);

        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen());
        self::assertTrue($exploration->deepen(), 'the read of id:b finds no new node');
        self::assertFalse($exploration->deepen());
        self::assertSame(2, $exploration->hops());
        self::assertSame([['id:a'], ['id:b']], $this->steps);
    }

    public function testKnownNode(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c');
        $this->givenEdges(['id:a', 'id:b'], ['id:a', 'id:c'], ['id:b', 'id:a'], ['id:b', 'id:c'], ['id:c', 'id:b']);
        $exploration = $this->exploration('id:a', 10);
        $exploration->reachAll();

        self::assertSame(3, $exploration->graph()->nodeCount());
        self::assertSame(5, $exploration->graph()->edgeCount());
        self::assertSame([['id:a'], ['id:b', 'id:c']], $this->steps);
    }

    public function testNodeOrder(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:d'], ['id:a', 'id:b'], ['id:a', 'id:c']);
        $exploration = $this->exploration('id:a', 10);
        $exploration->reachAll();

        self::assertSame([['id:a'], ['id:b', 'id:c', 'id:d']], $this->steps);
    }

    public function testRowOrder(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        // id:c > id:d is read before id:b > id:d.
        $this->givenEdges(['id:a', 'id:c'], ['id:a', 'id:b'], ['id:c', 'id:d'], ['id:b', 'id:d']);
        $exploration = $this->exploration('id:a', 10);
        $exploration->reachAll();

        self::assertSame(['id:a', 'id:b', 'id:d'], $exploration->graph()->fewestHops('id:a', 'id:d', 2)?->ids);
    }

    public function testNodePropsScope(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $this->exploration('id:a', 10)->reachAll();

        self::assertSame([], $this->propReads);
    }

    public function testNodeProps(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c');
        $this->givenEdges(['id:a', 'id:c'], ['id:a', 'id:b'], ['id:b', 'id:a']);
        $this->exploration('id:a', 10, self::nodeFilter(Filter\Condition::ne('id', 'z')))->reachAll();

        self::assertSame([['id:b', 'id:c']], $this->propReads, 'not for id:a, and not when nothing is new');
    }

    public function testNodeFilter(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:b'], ['id:a', 'id:c'], ['id:b', 'id:d']);
        $exploration = $this->exploration('id:a', 10, self::nodeFilter(Filter\Condition::ne('id', 'b')));
        $exploration->reachAll();

        self::assertSame(2, $exploration->graph()->nodeCount());
        self::assertSame(1, $exploration->graph()->edgeCount());
        self::assertSame([['id:a'], ['id:c']], $this->steps, 'id:b is not read');
    }

    public function testNodeFilterProps(): void
    {
        $this->givenNodes('id:a');
        $this->nodes['id:b'] = ['open' => true];
        $this->nodes['id:c'] = ['open' => false];
        $this->givenEdges(['id:a', 'id:b'], ['id:a', 'id:c']);
        $exploration = $this->exploration('id:a', 10, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::ne('open', false)])));
        $exploration->reachAll();

        self::assertSame(['id:a', 'id:b'], $exploration->graph()->fewestHops('id:a', 'id:b', 1)?->ids);
        self::assertNull($exploration->graph()->fewestHops('id:a', 'id:c', 1));
    }

    public function testNodesNoProps(): void
    {
        $this->givenNodes('id:a', 'id:b');
        // id:gone is an edge end that does not exist.
        $this->givenEdges(['id:a', 'id:b'], ['id:a', 'id:gone']);
        $exploration = $this->exploration('id:a', 10, self::nodeFilter(Filter\Condition::ne('id', 'z')));
        $exploration->reachAll();

        self::assertSame(2, $exploration->graph()->nodeCount());
        self::assertSame(1, $exploration->graph()->edgeCount());
    }

    public function testTerminals(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:b'], ['id:a', 'id:c'], ['id:b', 'id:d'], ['id:c', 'id:b']);
        $exploration = $this->exploration('id:a', 10, new Algorithm\Search\SearchScope(terminals: new Filter\Terminals(Filter\Condition::eq('id', 'b'))));
        $exploration->reachAll();

        $graph = $exploration->graph();
        self::assertSame(3, $graph->nodeCount(), 'id:b is added, id:d is not read');
        self::assertSame(3, $graph->edgeCount());
        self::assertSame([['id:a'], ['id:c']], $this->steps);
        self::assertSame([
            ['id' => 'id:b', 'hops' => 1, 'via' => 'id:a'],
            ['id' => 'id:c', 'hops' => 1, 'via' => 'id:a'],
        ], $graph->reachable('id:a', 10));
    }

    public function testStartNotTerminal(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $exploration = $this->exploration('id:a', 10, new Algorithm\Search\SearchScope(terminals: new Filter\Terminals(Filter\Condition::eq('id', 'a'))));
        $exploration->reachAll();

        self::assertSame(2, $exploration->graph()->nodeCount());
    }

    public function testEdgeFilter(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->edges = [
            ['id:a', 'id:b', ['km' => 1, 'open' => true]],
            ['id:a', 'id:c', ['km' => 1, 'open' => false]],
            ['id:a', 'id:d', ['open' => true]],
        ];
        $scope = new Algorithm\Search\SearchScope(weightProp: 'km', filter: new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]));
        $exploration = $this->exploration('id:a', 1, $scope);
        $exploration->reachAll();

        self::assertSame(4, $exploration->graph()->nodeCount());
        self::assertSame(1, $exploration->graph()->edgeCount());
        $paths = $exploration->graph()->cheapestPaths('id:a', 'id:b', 1, 1, false, null);
        self::assertCount(1, $paths);
        self::assertSame(1.0, $paths[0]->weight);
    }

    public function testStepScope(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $scope = self::nodeFilter(Filter\Condition::ne('id', 'z'));
        $scopes = [];
        $exploration = new Algorithm\Search\Exploration\FrontierExploration(
            from: 'id:a',
            maxHops: 1,
            scope: $scope,
            start: function (string $id, Algorithm\Search\SearchScope $s) use (&$scopes): ?array {
                $scopes[] = $s;

                return $this->nodes[$id] ?? null;
            },
            step: function (array $frontier, Algorithm\Search\SearchScope $s) use (&$scopes): array {
                $scopes[] = $s;

                return $this->rows($frontier);
            },
            props: function (array $ids, Algorithm\Search\SearchScope $s) use (&$scopes): array {
                $scopes[] = $s;

                return array_intersect_key($this->nodes, array_flip($ids));
            },
            routeData: static fn (): Algorithm\Search\Route\RouteData => new Algorithm\Search\Route\RouteData(),
        );
        $exploration->reachAll();

        self::assertSame([$scope, $scope, $scope], $scopes);
    }

    public function testReachAll(): void
    {
        $this->givenNodes('id:a', 'id:b', 'id:c', 'id:d');
        $this->givenEdges(['id:a', 'id:b'], ['id:b', 'id:c'], ['id:c', 'id:d']);
        $exploration = $this->exploration('id:a', 2);
        $exploration->reachAll();

        self::assertSame(2, $exploration->hops());
        self::assertSame(3, $exploration->graph()->nodeCount());
        self::assertFalse($exploration->deepen());
    }

    public function testLoaded(): void
    {
        $this->givenNodes('id:a', 'id:b');
        $this->givenEdges(['id:a', 'id:b']);
        $reports = [];
        $exploration = $this->exploration('id:a', 10, loaded: static function (Algorithm\Search\Graph\CompactGraph $graph, float $ms) use (&$reports): void {
            $reports[] = [$graph, $graph->nodeCount(), $ms];
        });
        $exploration->reachAll();

        self::assertCount(3, $reports, 'the start and two steps');
        self::assertSame([1, 2, 2], array_column($reports, 1));
        foreach ($reports as [$graph, , $ms]) {
            self::assertSame($exploration->graph(), $graph);
            self::assertGreaterThanOrEqual(0.0, $ms);
        }
        self::assertGreaterThanOrEqual($reports[0][2], $reports[1][2], 'the total read time');
        self::assertGreaterThanOrEqual($reports[1][2], $reports[2][2]);
    }

    public function testLoadedMissingStart(): void
    {
        $calls = 0;
        $exploration = $this->exploration('id:a', 10, loaded: static function () use (&$calls): void {
            $calls++;
        });
        $exploration->reachAll();

        self::assertSame(1, $calls);
    }

    public function testRouteData(): void
    {
        $data = new Algorithm\Search\Route\RouteData();
        $calls = [];
        $exploration = new Algorithm\Search\Exploration\FrontierExploration(
            from: 'id:a',
            maxHops: 1,
            scope: new Algorithm\Search\SearchScope(),
            start: static fn (): ?array => null,
            step: static fn (): array => [],
            props: static fn (): array => [],
            routeData: static function (array $ids, array $edges) use ($data, &$calls): Algorithm\Search\Route\RouteData {
                $calls[] = [$ids, $edges];

                return $data;
            },
        );

        self::assertSame($data, $exploration->routeData(['id:a', 'id:b'], [['id:a', 'id:b']]));
        self::assertSame([[['id:a', 'id:b'], [['id:a', 'id:b']]]], $calls);
    }

    private function givenNodes(string ...$ids): void
    {
        foreach ($ids as $id) {
            $this->nodes[$id] = [];
        }
    }

    /**
     * @param array{0: string, 1: string} ...$edges
     */
    private function givenEdges(array ...$edges): void
    {
        foreach ($edges as [$near, $far]) {
            $this->edges[] = [$near, $far, []];
        }
    }

    /**
     * @param list<string> $frontier
     *
     * @return list<StepRow>
     */
    private function rows(array $frontier): array
    {
        return array_values(array_filter($this->edges, static fn (array $row): bool => in_array($row[0], $frontier, true)));
    }

    private static function nodeFilter(Filter\Condition $condition): Algorithm\Search\SearchScope
    {
        return new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [$condition]));
    }

    /**
     * @param positive-int $maxHops
     * @param (\Closure(Algorithm\Search\Graph\CompactGraph, float): void)|null $loaded
     */
    private function exploration(string $from, int $maxHops, ?Algorithm\Search\SearchScope $scope = null, ?\Closure $loaded = null): Algorithm\Search\Exploration\FrontierExploration
    {
        return new Algorithm\Search\Exploration\FrontierExploration(
            from: $from,
            maxHops: $maxHops,
            scope: $scope ?? new Algorithm\Search\SearchScope(),
            start: fn (string $id): ?array => $this->nodes[$id] ?? null,
            step: function (array $frontier): array {
                $this->steps[] = $frontier;

                return $this->rows($frontier);
            },
            props: function (array $ids): array {
                $this->propReads[] = $ids;

                return array_intersect_key($this->nodes, array_flip($ids));
            },
            routeData: static fn (): Algorithm\Search\Route\RouteData => new Algorithm\Search\Route\RouteData(),
            loaded: $loaded,
        );
    }
}
