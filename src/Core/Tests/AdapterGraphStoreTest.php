<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rules that AdapterGraphStore checks before calling the adapter.
 *
 * A recording fake replaces the adapter, so the test also defines what every
 * adapter can expect.
 */
final class AdapterGraphStoreTest extends TestCase
{
    private Double\RecordingAdapter $adapter;
    private AdapterGraphStore $store;

    protected function setUp(): void
    {
        $this->adapter = new Double\RecordingAdapter();
        $this->store = new AdapterGraphStore($this->adapter);
    }

    public function testImplementation(): void
    {
        self::assertInstanceOf(GraphStoreInterface::class, $this->store);
        self::assertTrue((new \ReflectionClass(AdapterGraphStore::class))->isFinal());
        self::assertInstanceOf(Adapter\GraphAdapterInterface::class, $this->adapter);
    }

    /**
     * Search results and saved paths have the connection name of the store.
     */
    public function testSearchConnection(): void
    {
        $store = new AdapterGraphStore(new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])), 'main');
        $store->ensureSchema();
        $store->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());
        $store->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of());
        $store->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of(['w' => 1]));
        $store->savePath(Id\PathId::of('p'), Id\NodeId::list(['a', 'b']));

        self::assertSame('main', $store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('a'),
            to: Id\NodeId::of('b'),
        ))?->connection);
        self::assertSame(['main'], array_map(static fn (Traversal\Path $path): ?string => $path->connection, $store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('a'),
            to: Id\NodeId::of('b'),
            weightProp: 'w',
        ))));
        self::assertSame('main', $store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('a'),
        ))->connection);
        self::assertSame('main', $store->loadPath(Id\PathId::of('p'))?->connection);
        self::assertSame('main', $store->withNamespace(null)->connection);

        self::assertNull((new AdapterGraphStore($this->adapter))->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('a'),
        ))->connection);
    }

    public function testWrites(): void
    {
        $this->store->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['n' => 1]));
        self::assertSame(['id' => 'A', 'props' => ['n' => 1]], $this->adapter->last());

        $this->store->connect(Id\NodeId::of('A'), Id\NodeId::of('B'), Props\EdgeProps::of(['w' => 2.5]));
        self::assertSame(['from' => 'A', 'to' => 'B', 'props' => ['w' => 2.5]], $this->adapter->last());
    }

    public function testArrayProps(): void
    {
        $this->store->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['n' => 1]));
        self::assertSame(['id' => 'A', 'props' => ['n' => 1]], $this->adapter->last());

        $this->store->connect(Id\NodeId::of('A'), Id\NodeId::of('B'), Props\EdgeProps::of(['w' => 2.5]));
        self::assertSame(['from' => 'A', 'to' => 'B', 'props' => ['w' => 2.5]], $this->adapter->last());

        $this->store->savePath(Id\PathId::of('p'), Id\NodeId::list(['A', 'B']), Props\Props::of(['name' => 'P']));
        self::assertSame(['name' => 'P'], $this->adapter->last()['props']);

        $this->expectException(\InvalidArgumentException::class);
        $this->store->connect(Id\NodeId::of('A'), Id\NodeId::of('B'), Props\EdgeProps::of(['from' => 'x']));
    }

    public function testDeletes(): void
    {
        self::assertFalse($this->store->deleteNode(Id\NodeId::of('A')));
        self::assertSame(['deleteNode', ['id' => 'A']], $this->adapter->calls[0]);

        self::assertFalse($this->store->disconnect(Id\NodeId::of('A'), Id\NodeId::of('B')));
        self::assertSame(['disconnect', ['from' => 'A', 'to' => 'B']], $this->adapter->calls[1]);

        self::assertFalse($this->store->deletePath(Id\PathId::of('p')));
        self::assertSame(['deletePath', ['id' => 'p']], $this->adapter->calls[2]);
    }

    #[DataProvider('invalidWrites')]
    public function testInvalidWrites(\Closure $write): void
    {
        try {
            $write($this->store);
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame([], $this->adapter->calls);
    }

    /**
     * @return iterable<string, array{\Closure(AdapterGraphStore): mixed}>
     */
    public static function invalidWrites(): iterable
    {
        yield 'reserved node key' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['id' => 'x']))];
        yield 'reserved edge key from' => [static fn (AdapterGraphStore $s) => $s->connect(Id\NodeId::of('A'), Id\NodeId::of('B'), Props\EdgeProps::of(['from' => 'x']))];
        yield 'reserved edge key to' => [static fn (AdapterGraphStore $s) => $s->connect(Id\NodeId::of('A'), Id\NodeId::of('B'), Props\EdgeProps::of(['to' => 'x']))];
        yield 'reserved path key' => [static fn (AdapterGraphStore $s) => $s->savePath(Id\PathId::of('p'), Id\NodeId::list(['A', 'B']), Props\Props::of(['id' => 'x']))];
        yield 'injection in a key' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['a}) DETACH DELETE n //' => 1]))];
        yield 'nested value' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['a' => ['b' => 1]]))];
        yield 'mixed-type list' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['a' => [1, 'x']]))];
        yield 'int and float list' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['a' => [1, 2.5]]))];
        yield 'null value' => [static fn (AdapterGraphStore $s) => $s->upsertNode(Id\NodeId::of('A'), Props\NodeProps::of(['a' => null]))];
        yield 'path of one node' => [static fn (AdapterGraphStore $s) => $s->savePath(Id\PathId::of('p'), Id\NodeId::list(['A']))];
        yield 'bad weight name' => [static fn (AdapterGraphStore $s) => $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('A'),
            to: Id\NodeId::of('B'),
            weightProp: 'w`) //',
        ))];
        yield 'bad cost name' => [static fn (AdapterGraphStore $s) => $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('A'),
            to: Id\NodeId::of('B'),
            weightProp: 'w',
            costCap: new Algorithm\CheapestPaths\CostCap(prop: 'c c', max: 5),
        ))];
    }

    public function testPathNodeIds(): void
    {
        $this->store->savePath(Id\PathId::of('p'), Id\NodeId::list(['A', 'B', 7]));

        self::assertSame(['A', 'B', '7'], $this->adapter->last()['nodeIds']);
    }

    public function testImport(): void
    {
        $this->store->import(Node\Nodes::fromArray(['A' => ['n' => 1], 'B' => []]), Fixture\Edges::of([['A', 'B'], [1, 2, ['w' => 3]]]));

        self::assertSame(['A' => ['n' => 1], 'B' => []], $this->adapter->last()['nodes']);
        self::assertSame([['A', 'B', []], ['1', '2', ['w' => 3]]], $this->adapter->last()['edges']);
    }

    public function testImportInvalidRows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->import(Node\Nodes::fromArray(['A' => ['id' => 'x']]));
    }

    public function testAlgorithm(): void
    {
        $query = new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('A'),
            to: Id\NodeId::of('B'),
            maxHops: 3,
        );
        $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find($query);
        self::assertSame([Algorithm\FewestHops\FewestHops::class, ['query' => $query]], array_last($this->adapter->calls));

        self::assertTrue($this->store->supports(Algorithm\Reachable\Reachable::class));
        self::assertFalse($this->store->supports(Fixture\UnknownAlgorithm::class));
        $this->expectException(Algorithm\UnsupportedAlgorithmException::class);
        $this->store->algorithm(Fixture\UnknownAlgorithm::class);
    }

    public function testLastLoad(): void
    {
        self::assertSame(3, $this->store->lastLoad()->nodes ?? null);

        $quiet = new AdapterGraphStore(new class implements Adapter\GraphAdapterInterface {
            use Algorithm\AlgorithmProviderTrait;

            public function ensureSchema(): void
            {
            }

            public function reset(): void
            {
            }

            public function withNamespace(?string $namespace): static
            {
                return $this;
            }

            public function acceptsNamespace(string $namespace): bool
            {
                return true;
            }

            public function idProperty(): string
            {
                return 'id';
            }

            public function withIdProperty(?string $property): static
            {
                return $this;
            }

            public function namespaces(): array
            {
                return [];
            }

            public function counts(): Adapter\GraphCounts
            {
                return Adapter\GraphCounts::of(0, 0);
            }

            public function drop(): void
            {
            }

            public function upsertNode(Id\NodeId $id, Props\NodePropsInterface $props): void
            {
            }

            public function loadNode(Id\NodeId $id): ?Node\NodeWithProps
            {
                return null;
            }

            public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable
            {
                yield from [];
            }

            public function deleteNode(Id\NodeId $id): bool
            {
                return false;
            }

            public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface $props): void
            {
            }

            public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable
            {
                yield from [];
            }

            public function disconnect(Id\NodeId $from, Id\NodeId $to): bool
            {
                return false;
            }

            public function savePath(Id\PathId $id, array $nodeIds, Props\Props $props): void
            {
            }

            public function loadPath(Id\PathId $id): ?Traversal\SavedPath
            {
                return null;
            }

            public function paths(): iterable
            {
                yield from [];
            }

            public function deletePath(Id\PathId $id): bool
            {
                return false;
            }

            public function import(iterable $nodes, iterable $edges): void
            {
            }

            protected function algorithms(): Algorithm\Algorithms
            {
                return new Algorithm\Algorithms();
            }
        });
        self::assertNull($quiet->lastLoad());
    }
}
