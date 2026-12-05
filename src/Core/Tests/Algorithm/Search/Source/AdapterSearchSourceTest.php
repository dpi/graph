<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Source;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs on a FileAdapter that is never saved, so the graph stays in memory.
 */
#[CoversClass(Algorithm\Search\Source\AdapterSearchSource::class)]
final class AdapterSearchSourceTest extends TestCase
{
    private Adapter\File\FileAdapter $adapter;

    #[\Override]
    protected function setUp(): void
    {
        $this->adapter = new Adapter\File\FileAdapter(sys_get_temp_dir() . '/graph-search-source-' . bin2hex(random_bytes(4)));
    }

    public function testExploration(): void
    {
        $this->givenNodes('a', 'b', 'c', 'd');
        $this->connect('a', 'b');
        $this->connect('c', 'd');
        $exploration = $this->explore('id:a', 3);

        self::assertInstanceOf(Algorithm\Search\Exploration\WholeGraphExploration::class, $exploration);
        self::assertSame(4, $exploration->graph()->nodeCount(), 'nodes not connected to the start too');
        self::assertSame(2, $exploration->graph()->edgeCount());
        self::assertTrue($exploration->deepen());
        self::assertSame(3, $exploration->hops());
        self::assertFalse($exploration->deepen());
    }

    public function testEmptyGraph(): void
    {
        $exploration = $this->explore('id:a', 3);

        self::assertSame(0, $exploration->graph()->nodeCount());
        self::assertNull($exploration->graph()->fewestHops('id:a', 'id:a', 3));
    }

    public function testDirectionOut(): void
    {
        $this->givenNodes('a', 'b');
        $this->connect('a', 'b');
        $graph = $this->explore('id:a', 3)->graph();

        self::assertSame(['id:a', 'id:b'], $graph->fewestHops('id:a', 'id:b', 3)?->ids);
        self::assertNull($graph->fewestHops('id:b', 'id:a', 3));
    }

    public function testDirectionIn(): void
    {
        $this->givenNodes('a', 'b');
        $this->connect('a', 'b');
        $graph = $this->explore('id:b', 3, new Algorithm\Search\SearchScope(direction: Traversal\Direction::In))->graph();

        self::assertSame(['id:b', 'id:a'], $graph->fewestHops('id:b', 'id:a', 3)?->ids);
        self::assertNull($graph->fewestHops('id:a', 'id:b', 3));
    }

    public function testNodeFilter(): void
    {
        $this->givenNodes('a', 'b', 'c');
        $this->connect('a', 'b');
        $this->connect('b', 'c');
        $this->connect('a', 'c');
        $graph = $this->explore('id:a', 3, self::nodeFilter(Filter\Condition::ne('id', 'b')))->graph();

        self::assertSame(2, $graph->nodeCount());
        self::assertSame(1, $graph->edgeCount());
        self::assertSame(['id:a', 'id:c'], $graph->fewestHops('id:a', 'id:c', 3)?->ids);
    }

    public function testNodeFilterProps(): void
    {
        $this->adapter->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of(['open' => true]));
        $this->adapter->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of(['open' => false]));

        self::assertSame(1, $this->explore('id:a', 3, self::nodeFilter(Filter\Condition::eq('open', true)))->graph()->nodeCount());
    }

    public function testExemptStart(): void
    {
        $this->givenNodes('a', 'b', 'c');
        $this->connect('a', 'b');
        $this->connect('b', 'c');
        $graph = $this->explore('id:a', 3, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::eq('id', 'c')], exemptStart: true)))->graph();

        self::assertSame(3, $graph->nodeCount(), 'the graph is shared by all start nodes');
        self::assertSame(['id:b', 'id:c'], $graph->fewestHops('id:b', 'id:c', 3)?->ids, 'from another node than $from');
        self::assertNull($graph->fewestHops('id:a', 'id:c', 3), 'but never through one');
    }

    public function testEdgeFilter(): void
    {
        $this->givenNodes('a', 'b', 'c', 'd');
        $this->connect('a', 'b', ['km' => 1, 'open' => true]);
        $this->connect('a', 'c', ['km' => 1, 'open' => false]);
        $this->connect('a', 'd', ['open' => true]);
        $graph = $this->explore('id:a', 3, new Algorithm\Search\SearchScope(weightProp: 'km', filter: new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)])))->graph();

        self::assertSame(1, $graph->edgeCount());
        self::assertSame([1.0], array_map(static fn (Algorithm\Search\Route\Route $r): ?float => $r->weight, $graph->cheapestPaths('id:a', 'id:b', 5, 3, false, null)));
    }

    public function testTerminals(): void
    {
        $this->givenNodes('a', 'b', 'c');
        $this->connect('a', 'b');
        $this->connect('b', 'c');
        $graph = $this->explore('id:a', 3, new Algorithm\Search\SearchScope(terminals: new Filter\Terminals(Filter\Condition::eq('id', 'b'))))->graph();

        self::assertSame(['id:b'], array_column($graph->reachable('id:a', 3), 'id'));
        self::assertSame(['id:c'], array_column($graph->reachable('id:b', 3), 'id'), 'a terminal start can leave');
    }

    public function testTies(): void
    {
        $this->givenNodes('a', 'b', 'c', 'd');
        $this->connect('a', 'c');
        $this->connect('c', 'd');
        $this->connect('a', 'b');
        $this->connect('b', 'd');

        self::assertSame(['id:a', 'id:b', 'id:d'], $this->explore('id:a', 3)->graph()->fewestHops('id:a', 'id:d', 3)?->ids);
    }

    public function testRouteData(): void
    {
        $this->adapter->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of(['name' => 'A']));
        $this->adapter->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of(['name' => 'B']));
        $this->givenNodes('c');
        $this->connect('a', 'b', ['km' => 2]);
        $this->connect('b', 'c');

        $data = $this->explore('id:a', 3)->routeData(['id:a', 'id:b'], [['id:a', 'id:b']]);

        self::assertSame(['id:a', 'id:b'], array_keys($data->nodes), 'only the asked nodes');
        self::assertSame(['name' => 'B'], $data->node('id:b')->props->toArray());
        self::assertSame(Id\NodeId::of('b'), $data->node('id:b')->node->id());
        self::assertSame(["id:a\0id:b"], array_keys($data->edges), 'only the asked edges');
        self::assertSame(['km' => 2], $data->edge('id:a', 'id:b')->props->toArray());
    }

    public function testRouteDataNoEdges(): void
    {
        $this->givenNodes('a', 'b');
        $this->connect('a', 'b');

        $data = $this->explore('id:a', 3)->routeData(['id:b'], []);

        self::assertSame(['id:b'], array_keys($data->nodes));
        self::assertSame([], $data->edges);
    }

    public function testRouteDataMissing(): void
    {
        $this->givenNodes('a', 'b');

        $data = $this->explore('id:a', 3)->routeData(['id:a', 'id:gone'], [['id:a', 'id:b']]);

        self::assertSame(['id:a'], array_keys($data->nodes));
        self::assertSame([], $data->edges);
    }

    public function testQualifiedIds(): void
    {
        $adapter = $this->adapter->withIdProperty('uuid');
        foreach (['a', 'b'] as $id) {
            $adapter->upsertNode(Id\NodeId::of($id), Props\NodeProps::of());
        }
        $adapter->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of());

        $exploration = new Algorithm\Search\Source\AdapterSearchSource($adapter)->explore('uuid:a', 3, new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [Filter\Condition::ne('uuid', 'z')])));
        self::assertSame(['uuid:a', 'uuid:b'], $exploration->graph()->fewestHops('uuid:a', 'uuid:b', 3)?->ids, 'the filter sees the id in the adapter id property');

        $data = $exploration->routeData(['uuid:a', 'uuid:b'], [['uuid:a', 'uuid:b']]);
        self::assertSame(Id\NodeId::of('a'), $data->node('uuid:a')->node->id());
        self::assertSame(["uuid:a\0uuid:b"], array_keys($data->edges));
    }

    private function givenNodes(string ...$ids): void
    {
        foreach ($ids as $id) {
            $this->adapter->upsertNode(Id\NodeId::of($id), Props\NodeProps::of());
        }
    }

    /**
     * @param array<string,mixed> $props
     */
    private function connect(string $from, string $to, array $props = []): void
    {
        $this->adapter->connect(Id\NodeId::of($from), Id\NodeId::of($to), Props\EdgeProps::of($props));
    }

    /**
     * @param positive-int $maxHops
     */
    private function explore(string $from, int $maxHops, Algorithm\Search\SearchScope $scope = new Algorithm\Search\SearchScope()): Algorithm\Search\Exploration\ExplorationInterface
    {
        return new Algorithm\Search\Source\AdapterSearchSource($this->adapter)->explore($from, $maxHops, $scope);
    }

    private static function nodeFilter(Filter\Condition $condition): Algorithm\Search\SearchScope
    {
        return new Algorithm\Search\SearchScope(filter: new Filter\PathFilter(nodes: [$condition]));
    }
}
