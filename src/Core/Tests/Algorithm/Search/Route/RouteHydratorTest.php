<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Route;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Route\RouteHydrator::class)]
final class RouteHydratorTest extends TestCase
{
    /**
     * @var list<array{list<string>, list<array{0: string, 1: string}>}>
     */
    private array $reads = [];

    public function testNoRoutes(): void
    {
        self::assertSame([], Algorithm\Search\Route\RouteHydrator::paths([], $this->data(...)));
        self::assertSame([], $this->reads);
    }

    public function testPath(): void
    {
        $paths = Algorithm\Search\Route\RouteHydrator::paths([new Algorithm\Search\Route\Route(['id:a', 'id:b', 'id:c'], 2.0, 3.0)], $this->data(...));

        self::assertCount(1, $paths);
        $path = $paths[0];
        self::assertSame(['a', 'b', 'c'], array_map(static fn (Node\NodeWithProps $n): string => $n->node->id()->value, $path->nodes));
        self::assertSame(['a -> b', 'b -> c'], array_map(static fn (Edge\EdgeWithProps $e): string => (string) $e->id, $path->edges));
        self::assertSame(['label' => 'b'], $path->nodes[1]->props->toArray());
        self::assertSame(['key' => 'b>c'], $path->edges[1]->props->toArray());
        self::assertSame(2.0, $path->weight);
        self::assertSame(3.0, $path->cost);
    }

    public function testSingleNodePath(): void
    {
        $paths = Algorithm\Search\Route\RouteHydrator::paths([new Algorithm\Search\Route\Route(['id:a'])], $this->data(...));

        self::assertCount(1, $paths[0]->nodes);
        self::assertSame([], $paths[0]->edges);
        self::assertNull($paths[0]->weight);
        self::assertNull($paths[0]->cost);
        self::assertSame([[['id:a'], []]], $this->reads);
    }

    public function testSingleRead(): void
    {
        $paths = Algorithm\Search\Route\RouteHydrator::paths([
            new Algorithm\Search\Route\Route(['id:a', 'id:b', 'id:d']),
            new Algorithm\Search\Route\Route(['id:a', 'id:c', 'id:d']),
            new Algorithm\Search\Route\Route(['id:a', 'id:b', 'id:d']),
        ], $this->data(...));

        self::assertCount(3, $paths);
        self::assertSame([[
            ['id:a', 'id:b', 'id:d', 'id:c'],
            [['id:a', 'id:b'], ['id:b', 'id:d'], ['id:a', 'id:c'], ['id:c', 'id:d']],
        ]], $this->reads);
        self::assertSame($paths[0]->nodes[0], $paths[1]->nodes[0], 'the same node data');
    }

    public function testMissingData(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Algorithm\Search\Route\RouteHydrator::paths(
            [new Algorithm\Search\Route\Route(['id:a', 'id:b'])],
            static fn (): Algorithm\Search\Route\RouteData => new Algorithm\Search\Route\RouteData(),
        );
    }

    public function testNoRows(): void
    {
        $result = Algorithm\Search\Route\RouteHydrator::reached([], $this->data(...), new Adapter\Storage\StorageIds());

        self::assertCount(0, $result);
        self::assertSame([], $this->reads);
    }

    public function testReached(): void
    {
        $result = Algorithm\Search\Route\RouteHydrator::reached([
            ['id' => 'id:b', 'hops' => 1, 'via' => 'id:a'],
            ['id' => 'id:c', 'hops' => 2, 'via' => 'id:b'],
        ], $this->data(...), new Adapter\Storage\StorageIds());

        self::assertSame([[['id:b', 'id:c'], []]], $this->reads, 'only the reached nodes, not the start');
        self::assertSame([Id\NodeId::of('b'), Id\NodeId::of('c')], $result->ids());
        self::assertSame(1, $result->hops(Id\NodeId::of('b')));
        self::assertSame(Id\NodeId::of('a'), $result->via(Id\NodeId::of('b')));
        self::assertSame(2, $result->hops(Id\NodeId::of('c')));
        self::assertSame(Id\NodeId::of('b'), $result->via(Id\NodeId::of('c')));
        self::assertSame(['label' => 'c'], $result->props(Id\NodeId::of('c'))->toArray());
    }

    public function testViaIdProperty(): void
    {
        $result = Algorithm\Search\Route\RouteHydrator::reached(
            [['id' => 'uuid:b', 'hops' => 1, 'via' => 'id:a']],
            $this->data(...),
            new Adapter\Storage\StorageIds('uuid'),
        );

        self::assertSame(Id\NodeId::of('a', 'id'), $result->via(Id\NodeId::of('b', 'uuid')));
    }

    /**
     * Reads the data of every qualified id: a node with the value as `label`,
     * and an edge with "from>to" as `key`.
     *
     * @param list<string> $ids
     * @param list<array{0: string, 1: string}> $edges
     */
    private function data(array $ids, array $edges): Algorithm\Search\Route\RouteData
    {
        $this->reads[] = [$ids, $edges];
        $storage = new Adapter\Storage\StorageIds();
        $node = static function (string $qualified) use ($storage): Node\NodeWithProps {
            $id = $storage->id($qualified);

            return new Node\NodeWithProps(new Node\Node($id), Props\NodeProps::of(['label' => $id->value]));
        };
        $nodes = [];
        foreach ($ids as $id) {
            $nodes[$id] = $node($id);
        }
        $found = [];
        foreach ($edges as [$from, $to]) {
            $found["{$from}\0{$to}"] = new Edge\EdgeWithProps(
                Edge\Edge::of($nodes[$from]->node, $nodes[$to]->node),
                Props\EdgeProps::of(['key' => $storage->id($from)->value . '>' . $storage->id($to)->value]),
            );
        }

        return new Algorithm\Search\Route\RouteData($nodes, $found);
    }
}
