<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Contract;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Tests;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The required behaviour of a GraphAdapterInterface.
 *
 * Each adapter test extends the contract and implements createAdapter(). The
 * tests use GraphStoreInterface on the demo data, so every adapter must behave
 * the same.
 *
 * Assertions do not check the order of ties or int versus float, because
 * backends can differ there.
 *
 * Each test class runs in a separate random graph namespace, so test runs on
 * the same server never see the data of other runs. The namespace is dropped
 * when the class finishes. A namespace left by a crashed run is named
 * test_<hex>, and can be dropped manually.
 */
abstract class AbstractGraphAdapterContract extends TestCase
{
    final protected GraphStoreInterface $store;
    final protected Adapter\GraphAdapterInterface $adapter;

    /**
     * The namespace of this test class.
     */
    final protected static string $namespace;

    /**
     * The last adapter from setUp().
     *
     * tearDownAfterClass() drops the namespace of this adapter.
     */
    private static ?Adapter\GraphAdapterInterface $isolated = null;

    abstract protected function createAdapter(): Adapter\GraphAdapterInterface;

    /**
     * Returns the adapter for the namespace of this class.
     *
     * When the adapter storage is already private to the test, the adapter can
     * keep the default namespace.
     */
    protected function isolate(Adapter\GraphAdapterInterface $adapter): Adapter\GraphAdapterInterface
    {
        return $adapter->withNamespace(static::$namespace);
    }

    /**
     * The property names from unusualPropertyNames() that this adapter rejects
     * with UnsupportedPropertyNameException.
     *
     * @return list<string>
     */
    protected static function unsupportedPropertyNames(): array
    {
        return [];
    }

    /**
     * Saves the adapter writes to storage, for adapters that keep writes in
     * memory until save.
     */
    protected function persist(Adapter\GraphAdapterInterface $adapter): void
    {
    }

    #[\Override]
    final public static function setUpBeforeClass(): void
    {
        static::$namespace = 'test_' . bin2hex(random_bytes(6));
    }

    #[\Override]
    final public static function tearDownAfterClass(): void
    {
        self::$isolated?->drop();
        self::$isolated = null;
    }

    #[\Override]
    final protected function setUp(): void
    {
        $this->adapter = self::$isolated = $this->isolate($this->createAdapter());
        $this->store = new AdapterGraphStore($this->adapter);
        $this->store->ensureSchema();
        $this->store->reset();
        Source\DemoData::load($this->store);
    }

    // ------------------------------------------------------------ props
    // factory

    final public function testPropsFactory(): void
    {
        if (!$this->adapter instanceof Adapter\Storage\PropsFactoryAwareInterface) {
            self::markTestSkipped('The adapter takes no props factory');
        }
        $this->adapter->setPropsFactory(new Tests\Fixture\CityPropsFactory());
        [$lon, $bru, $vie] = [Id\NodeId::of('LON'), Id\NodeId::of('BRU'), Id\NodeId::of('VIE')];

        $london = $this->store->loadNode($lon)?->props;
        self::assertInstanceOf(Tests\Fixture\CityProps::class, $london);
        self::assertSame('London', $london->name);
        $road = $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $lon,
        ))->get(Edge\Edge::of(new Node\Node($lon), new Node\Node($bru)))?->props;
        self::assertInstanceOf(Tests\Fixture\RoadProps::class, $road);
        self::assertSame(380, $road->distanceKm);

        foreach ($this->store->nodes() as $props) {
            self::assertInstanceOf(Tests\Fixture\CityProps::class, $props);
        }
        foreach ($this->store->nodes(new Filter\Criteria\NodeCriteria(['country' => 'DE'])) as $props) {
            self::assertInstanceOf(Tests\Fixture\CityProps::class, $props);
        }
        foreach ($this->store->edges() as $props) {
            self::assertInstanceOf(Tests\Fixture\RoadProps::class, $props);
        }
        foreach ($this->store->edges(new Filter\Criteria\EdgeCriteria(['open' => true], limit: 3)) as $props) {
            self::assertInstanceOf(Tests\Fixture\RoadProps::class, $props);
        }
        foreach ($this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: $lon,
            maxHops: 2,
        )) as $props) {
            self::assertInstanceOf(Tests\Fixture\CityProps::class, $props);
        }
        $paths = [
            $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $lon,
                to: $vie,
            )),
            ...$this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                from: $lon,
                to: $vie,
                weightProp: 'distanceKm',
            )),
            $this->store->loadPath(Id\PathId::of('grand-tour')),
        ];
        foreach ($paths as $path) {
            self::assertNotNull($path);
            foreach ($path->nodes as $node) {
                self::assertInstanceOf(Tests\Fixture\CityProps::class, $node->props);
            }
            foreach ($path->edges as $edge) {
                self::assertInstanceOf(Tests\Fixture\RoadProps::class, $edge->props);
            }
        }

        $namespaced = $this->adapter->withNamespace(static::$namespace . '_props');
        self::assertInstanceOf(Adapter\Storage\PropsFactoryAwareInterface::class, $namespaced);
        $other = new AdapterGraphStore($namespaced);
        // left over from a failed run
        $other->drop();
        $other->ensureSchema();
        try {
            $other->upsertNode($lon, Props\NodeProps::of(['name' => 'London']));
            self::assertInstanceOf(Tests\Fixture\CityProps::class, $other->loadNode($lon)?->props, 'Another namespace keeps the props factory');
        } finally {
            $other->drop();
        }
    }

    // ------------------------------------------------------------ namespaces

    final public function testNamespaceIsolation(): void
    {
        $a = new AdapterGraphStore($this->adapter->withNamespace(static::$namespace . '_a'));
        $b = new AdapterGraphStore($this->adapter->withNamespace(static::$namespace . '_b'));
        foreach ([$a, $b] as $store) {
            // left over from a failed run
            $store->drop();
            $store->ensureSchema();
        }

        try {
            $a->import(Node\Nodes::fromArray(['LON' => ['name' => 'London A'], 'A1' => []]), Tests\Fixture\Edges::of([['LON', 'A1', []]]));
            $b->import(Node\Nodes::fromArray(['LON' => ['name' => 'London B'], 'B1' => []]), Tests\Fixture\Edges::of([['LON', 'B1', []]]));
            $a->savePath(Id\PathId::of('a-path'), Id\NodeId::list(['LON', 'A1']));

            // each namespace sees only the namespace data, and not the demo
            // data in the test namespace
            self::assertSame(Id\NodeId::list(['LON', 'A1']), $a->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('A1'),
            ))?->ids());
            self::assertSame('London A', $a->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            ))?->nodes[0]->props['name'] ?? null);
            self::assertNull($a->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('B1'),
            )));
            self::assertNull($a->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('PAR'),
            )));
            self::assertSame('London B', $b->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            ))?->nodes[0]->props['name'] ?? null);
            self::assertNull($b->loadPath(Id\PathId::of('a-path')));
            self::assertEqualsCanonicalizing(['A1', 'LON'], Node\Nodes::of($a->nodes())->ids());
            self::assertEquals([['LON', 'A1', []]], Tests\Fixture\Edges::values($a->edges()));
            self::assertSame([Id\PathId::of('a-path')], Path\Paths::of($a->paths())->ids());
            self::assertEqualsCanonicalizing(['B1', 'LON'], Node\Nodes::of($b->nodes())->ids());
            self::assertSame([], Path\Paths::of($b->paths())->ids());
            self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('A1'),
            )));
            self::assertSame('London', $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            ))?->nodes[0]->props['name'] ?? null);

            // reset and drop do not change the other namespaces
            $a->reset();
            self::assertNull($a->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            )));
            self::assertSame(Id\NodeId::list(['LON', 'B1']), $b->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('B1'),
            ))?->ids());
            self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('VIE'),
            ))?->hops());

            $b->drop();
            self::assertSame(Id\NodeId::list(['LON', 'PAR']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('PAR'),
            ))?->ids());
            $b->ensureSchema();
            self::assertNull($b->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            )));
            $b->upsertNode(Id\NodeId::of('LON'), Props\NodeProps::of());
            self::assertSame(Id\NodeId::list(['LON']), $b->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of('LON'),
                to: Id\NodeId::of('LON'),
                maxHops: 0,
            ))?->ids());
        } finally {
            $a->drop();
            $b->drop();
        }
    }

    final public function testNamespaces(): void
    {
        $namespace = static::$namespace . '_listed';
        $listed = $this->adapter->withNamespace($namespace);
        // left over from a failed run
        $listed->drop();
        self::assertNotContains($namespace, $this->adapter->namespaces());

        try {
            $listed->ensureSchema();
            $listed->upsertNode(Id\NodeId::of('LON'), Props\NodeProps::of());
            $this->persist($listed);

            $namespaces = $this->adapter->namespaces();
            self::assertContains($namespace, $namespaces);
            // from any adapter namespace
            self::assertContains($namespace, $listed->namespaces());
            $sorted = array_values(array_unique($namespaces));
            sort($sorted);
            self::assertSame($sorted, $namespaces);

            $listed->drop();
            self::assertNotContains($namespace, $this->adapter->namespaces());
        } finally {
            $listed->drop();
        }
    }

    final public function testCounts(): void
    {
        $nodes = $edges = 0;
        foreach ($this->adapter->nodes() as $ignored) {
            ++$nodes;
        }
        foreach ($this->adapter->edges() as $ignored) {
            ++$edges;
        }
        self::assertGreaterThan(0, $edges);
        $counts = $this->adapter->counts();
        self::assertSame([$nodes, $edges], [$counts->nodes(), $counts->edges()]);

        $this->store->disconnect(Id\NodeId::of('LON'), Id\NodeId::of('PAR'));
        // Counted on first read, so the count shows the graph at that time, and
        // does not count again.
        $later = $this->adapter->counts();
        self::assertSame([$nodes, $edges - 1], [$later->nodes(), $later->edges()]);
        self::assertSame($edges, $counts->edges());

        // a namespace with no schema
        $none = $this->adapter->withNamespace(static::$namespace . '_none');
        $none->drop();
        self::assertSame([0, 0], [$none->counts()->nodes(), $none->counts()->edges()]);
    }

    final public function testInvalidNamespace(): void
    {
        self::assertFalse($this->adapter->acceptsNamespace('a) DETACH DELETE n //'));
        $this->expectException(\InvalidArgumentException::class);
        (void) $this->adapter->withNamespace('a) DETACH DELETE n //');
    }

    /**
     * withNamespace() accepts the same namespaces as acceptsNamespace(), and
     * rejects the rest, for any adapter rule.
     */
    final public function testWithNamespace(): void
    {
        self::assertTrue($this->adapter->acceptsNamespace(static::$namespace));
        foreach (['staging', 'Staging', 'a-b', 'a.b', '1st', '', '.hidden', 'a/b', 'a:b', '{a}', str_repeat('a', 65)] as $namespace) {
            try {
                (void) $this->adapter->withNamespace($namespace);
                $took = true;
            } catch (\InvalidArgumentException) {
                $took = false;
            }
            self::assertSame($this->adapter->acceptsNamespace($namespace), $took, $namespace);
        }
        foreach (['', 'a/b', 'a:b', '{a}', str_repeat('a', 65)] as $namespace) {
            self::assertFalse($this->adapter->acceptsNamespace($namespace), $namespace);
        }
    }

    // ------------------------------------------------------------ id
    // properties

    final public function testIdProperty(): void
    {
        $uuid = Id\NodeId::of('LON', 'uuid');
        $this->store->upsertNode($uuid, Props\NodeProps::of(['name' => 'London by uuid', 'id' => 'not the id']));
        $this->store->connect($uuid, Id\NodeId::of('PAR'), Props\EdgeProps::of(['distanceKm' => 1]));
        $this->store->connect(Id\NodeId::of('BRU'), $uuid, Props\EdgeProps::of(['distanceKm' => 1]));

        self::assertSame('London', $this->store->loadNode(Id\NodeId::of('LON'))?->props['name']);
        $loaded = $this->store->loadNode($uuid);
        self::assertSame($uuid, $loaded?->node->id());
        self::assertEqualsCanonicalizing(['id' => 'not the id', 'name' => 'London by uuid', 'uuid' => 'LON'], $loaded->props->toArray());
        self::assertNull($this->store->loadNode(Id\NodeId::of('PAR', 'uuid')));

        self::assertSame([$uuid], Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(ids: [$uuid, Id\NodeId::of('PAR', 'uuid')])))->ids());
        self::assertSame([[$uuid, Id\NodeId::of('PAR')]], self::ends($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $uuid,
        ))));
        self::assertSame([[Id\NodeId::of('BRU'), $uuid]], self::ends($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $uuid,
            direction: Traversal\Direction::In,
        ))));
        self::assertSame([[$uuid, Id\NodeId::of('PAR')]], self::ends($this->store->edges(new Filter\Criteria\EdgeCriteria(ids: [Edge\Edge::of(new Node\Node($uuid), new Node\Node(Id\NodeId::of('PAR')))]))));
        self::assertSame([$uuid, Id\NodeId::of('PAR')], $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: $uuid,
            to: Id\NodeId::of('PAR'),
        ))?->ids());
        self::assertSame([Id\NodeId::of('BRU'), $uuid, Id\NodeId::of('PAR')], $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('BRU'),
            to: Id\NodeId::of('PAR'),
            weightProp: 'distanceKm',
            limit: 1,
            filter: new Filter\PathFilter(nodes: [Filter\Condition::ne('name', 'London')]),
        ))[0]->ids());
        $reached = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('BRU'),
            maxHops: 1,
        ));
        self::assertTrue($reached->has($uuid));
        self::assertSame(Id\NodeId::of('BRU'), $reached->via($uuid));

        $this->store->savePath(Id\PathId::of('by-uuid'), [Id\NodeId::of('BRU'), $uuid, Id\NodeId::of('PAR')]);
        self::assertSame([Id\NodeId::of('BRU'), $uuid, Id\NodeId::of('PAR')], $this->store->loadPath(Id\PathId::of('by-uuid'))?->ids());
        $this->store->deletePath(Id\PathId::of('by-uuid'));

        self::assertTrue($this->store->deleteNode($uuid));
        self::assertNull($this->store->loadNode($uuid));
        self::assertSame('London', $this->store->loadNode(Id\NodeId::of('LON'))?->props['name']);
        self::assertNotContains([Id\NodeId::of('BRU'), $uuid], self::ends($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('BRU'),
        ))));
    }

    /**
     * Property tests and filter node conditions see the node id as a property,
     * under the id property name.
     */
    final public function testIdPropertyStored(): void
    {
        $nodes = new Node\Nodes();
        $nodes[new Node\Node(Id\NodeId::of('LON', 'uuid'))] = Props\NodeProps::of(['name' => 'London by uuid']);
        $this->store->import($nodes, (static function (): \Generator {
            yield Edge\Edge::of(new Node\Node(Id\NodeId::of('PAR')), new Node\Node(Id\NodeId::of('LON', 'uuid'))) => Props\EdgeProps::of();
        })());

        self::assertSame([Id\NodeId::of('LON', 'uuid')], Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::eq('uuid', 'LON')])))->ids());
        self::assertSame([Id\NodeId::of('LON')], Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::eq('id', 'LON')])))->ids());

        $toUuids = new Filter\PathFilter(nodes: [Filter\Condition::ne('uuid', 'nothing')], exemptStart: true);
        self::assertSame([Id\NodeId::of('PAR'), Id\NodeId::of('LON', 'uuid')], $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('PAR'),
            to: Id\NodeId::of('LON', 'uuid'),
            filter: $toUuids,
        ))?->ids());
        self::assertSame([Id\NodeId::of('LON', 'uuid')], $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('PAR'),
            maxHops: 1,
            filter: new Filter\PathFilter(nodes: [Filter\Condition::eq('uuid', 'LON')], exemptStart: true),
        ))->ids());
    }

    /**
     * Node properties include the node id under the id property, unless the id
     * property is `id`.
     *
     * The id is always included, even when not written, and a different value
     * is rejected.
     */
    final public function testIdInProps(): void
    {
        foreach ([[Id\NodeId::of('LON', 'uuid'), 'uuid'], [Id\NodeId::of('LON'), 'id'], [Id\NodeId::of('LON'), '_qualifiedId']] as [$id, $property]) {
            try {
                $this->store->upsertNode($id, Props\NodeProps::of([$property => 'x']));
                self::fail("{$property} on {$id}");
            } catch (\InvalidArgumentException) {
                self::assertSame('London', $this->store->loadNode(Id\NodeId::of('LON'))?->props['name']);
            }
        }

        $this->store->upsertNode(Id\NodeId::of('LON'), Props\NodeProps::of(['id' => 'LON', 'name' => 'London again']));
        self::assertEqualsCanonicalizing(['country' => 'GB', 'name' => 'London again', 'population' => 8900000], $this->store->loadNode(Id\NodeId::of('LON'))?->props->toArray());
        $this->store->upsertNode(Id\NodeId::of('LON', 'uuid'), Props\NodeProps::of(['uuid' => 'LON']));
        $this->store->upsertNode(Id\NodeId::of('PAR', 'uuid'), Props\NodeProps::of());
        self::assertSame(['uuid' => 'LON'], $this->store->loadNode(Id\NodeId::of('LON', 'uuid'))?->props->toArray());
        self::assertSame(['uuid' => 'PAR'], $this->store->loadNode(Id\NodeId::of('PAR', 'uuid'))?->props->toArray());
        self::assertSame(['uuid' => 'PAR'], Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(ids: [Id\NodeId::of('PAR', 'uuid')])))[Id\NodeId::of('PAR', 'uuid')]->toArray());

        $this->expectException(\InvalidArgumentException::class);
        $this->store->upsertNode(Id\NodeId::of('LON', '_qualifiedId'), Props\NodeProps::of());
    }

    final public function testDefaultIdProperty(): void
    {
        self::assertSame('id', $this->adapter->idProperty());
        $this->persist($this->adapter);
        $uuids = new AdapterGraphStore($this->adapter->withIdProperty('uuid'));
        self::assertSame('uuid', $uuids->adapter->idProperty());
        self::assertSame('id', $this->adapter->idProperty());

        // The same nodes: for the adapter with id property `uuid`, ids stored
        // in `id` are NodeIds with property `id`.
        self::assertNull($uuids->loadNode(Id\NodeId::of('LON')));
        $london = $uuids->loadNode(Id\NodeId::of('LON', 'id'));
        self::assertSame(Id\NodeId::of('LON', 'id'), $london?->node->id());
        self::assertSame('London', $london->props['name']);
        self::assertSame([Id\NodeId::of('LON', 'id'), Id\NodeId::of('PAR', 'id')], $uuids->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON', 'id'),
            to: Id\NodeId::of('PAR', 'id'),
        ))?->ids());

        $uuids->upsertNode(Id\NodeId::of('X'), Props\NodeProps::of(['name' => 'X by uuid']));
        $uuids->connect(Id\NodeId::of('LON', 'id'), Id\NodeId::of('X'), Props\EdgeProps::of());
        self::assertSame([Id\NodeId::of('LON', 'id'), Id\NodeId::of('X')], $uuids->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON', 'id'),
            to: Id\NodeId::of('X'),
        ))?->ids());
        $this->persist($uuids->adapter);

        $ids = new AdapterGraphStore($uuids->adapter->withIdProperty(null));
        self::assertSame('id', $ids->adapter->idProperty());
        self::assertSame('X by uuid', $ids->loadNode(Id\NodeId::of('X', 'uuid'))?->props['name']);
        self::assertNull($ids->loadNode(Id\NodeId::of('X')));
        self::assertSame([Id\NodeId::of('LON'), Id\NodeId::of('X', 'uuid')], $ids->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('X', 'uuid'),
        ))?->ids());

        $this->expectException(\InvalidArgumentException::class);
        (void) $this->adapter->withIdProperty(Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY);
    }

    final public function testNamespaceIdProperty(): void
    {
        self::assertSame('uuid', $this->adapter->withIdProperty('uuid')->withNamespace(static::$namespace . '_kept')->idProperty());
    }

    // ------------------------------------------------------------ everything

    final public function testReadBack(): void
    {
        $demo = new Source\DemoData();

        self::assertEquals($demo->nodes()->toArray(), Node\Nodes::of($this->store->nodes())->toArray());
        self::assertEquals(self::byPair($demo->edges()), self::byPair($this->store->edges()));
        self::assertEquals(iterator_to_array($demo->paths()), iterator_to_array($this->store->paths()));
    }

    final public function testEdgesOfNode(): void
    {
        $every = self::byPair($this->store->edges());
        $of = static fn (string $end): array => array_filter($every, static fn (string $pair): bool => str_contains($pair, $end), \ARRAY_FILTER_USE_KEY);

        self::assertNotSame([], $of('LON>'));
        self::assertEquals($of('LON>'), self::byPair($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('LON'),
        ))));
        self::assertEquals($of('>VIE'), self::byPair($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('VIE'),
            direction: Traversal\Direction::In,
        ))));
        // the roads fan out from London
        self::assertCount(0, $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('LON'),
            direction: Traversal\Direction::In,
        )));
        self::assertCount(0, $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('nowhere'),
        )));
        self::assertCount(0, $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('nowhere'),
            direction: Traversal\Direction::In,
        )));
    }

    final public function testEdgesOfNodes(): void
    {
        self::assertEqualsCanonicalizing(['LON>BRU', 'LON>PAR', 'PAR>BRU', 'PAR>LYS'], array_keys(self::byPair($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::list(['LON', 'PAR', 'nowhere']),
        )))));
        self::assertEqualsCanonicalizing(['LYS>MIL', 'MIL>ROM', 'MUC>MIL', 'VIE>ROM', 'ZRH>MIL'], array_keys(self::byPair($this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::list(['MIL', 'ROM']),
            direction: Traversal\Direction::In,
        )))));
        self::assertCount(0, $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: [],
        )));
        self::assertCount(0, $this->store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: [],
            direction: Traversal\Direction::In,
        )));
    }

    /**
     * The ids of both nodes of each edge, in order.
     *
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return list<array{0: Id\NodeId, 1: Id\NodeId}>
     */
    private static function ends(iterable $edges): array
    {
        $ends = [];
        foreach ($edges as $edge => $props) {
            $ends[] = [$edge->from->id(), $edge->to->id()];
        }

        return $ends;
    }

    /**
     * The id of the edge between two plain nodes.
     */
    private static function edge(string $from, string $to): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node(Id\NodeId::of($from)), new Node\Node(Id\NodeId::of($to)));
    }

    /**
     * Edges keyed "from>to", without the DemoData updatedAt (the edge creation
     * time).
     *
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return array<string, array<string,mixed>>
     */
    private static function byPair(iterable $edges): array
    {
        $out = [];
        foreach ($edges as $edge => $props) {
            $out["{$edge->from->id()->value}>{$edge->to->id()->value}"] = $props->without('updatedAt')->toArray();
        }

        return $out;
    }

    /**
     * @return list<array{0: string, 1: int}>
     *   each reached node and the hops
     */
    private static function hops(Traversal\ReachableResult $reached): array
    {
        return array_map(static fn (Id\NodeId $id): array => [$id->value, $reached->hops($id)], $reached->ids());
    }

    /**
     * @return list<array{0: string, 1: int, 2: string}>
     *   each reached node, the hops, and the previous node
     */
    private static function steps(Traversal\ReachableResult $reached): array
    {
        return array_map(static fn (Id\NodeId $id): array => [$id->value, $reached->hops($id), $reached->via($id)->value], $reached->ids());
    }

    // ------------------------------------------------------------ fewestHops

    final public function testFewestHops(): void
    {
        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ));

        self::assertNotNull($path);
        self::assertSame(4, $path->hops());
        // ends on the toll road: edge data ignored
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'FRA', 'MUC', 'VIE']), $path->ids());
        self::assertSame('Brussels', $path->nodes[1]->props['name']);
        self::assertSame(['LON', 'BRU'], [$path->edges[0]->id->from->id()->value, $path->edges[0]->id->to->id()->value]);
        self::assertTrue($path->edges[3]->props['toll']);
    }

    final public function testFewestHopsFilter(): void
    {
        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            filter: Source\DemoData::passable(),
        ));

        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $path?->ids());
    }

    final public function testFewestHopsMaxHops(): void
    {
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            maxHops: 3,
        )));
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            maxHops: 4,
        ))?->hops());
    }

    final public function testFewestHopsSelf(): void
    {
        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('PAR'),
            to: Id\NodeId::of('PAR'),
        ));

        self::assertSame(Id\NodeId::list(['PAR']), $path?->ids());
        self::assertSame(0, $path->hops());
        // Zurich is closed
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ZRH'),
            filter: Source\DemoData::passable(),
        )));
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('NOPE'),
            to: Id\NodeId::of('NOPE'),
        )));
    }

    final public function testFewestHopsDirection(): void
    {
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('VIE'),
            to: Id\NodeId::of('LON'),
        )));
    }

    final public function testFewestHopsUnknownNode(): void
    {
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('NOPE'),
        )));
    }

    final public function testFewestHopsNumericFilter(): void
    {
        // rules out the 435 km Munich-Vienna road
        $filter = new Filter\PathFilter(edges: [Filter\Condition::lt('distanceKm', 430)]);

        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            filter: $filter,
        ));
        // via the closed road: only distance is tested
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'FRA', 'MUC', 'PRG', 'VIE']), $path?->ids());
    }

    final public function testExemptStart(): void
    {
        // Zurich is closed
        $filter = new Filter\PathFilter(nodes: [Filter\Condition::ne('closed', true)]);
        $exempt = new Filter\PathFilter(nodes: [Filter\Condition::ne('closed', true)], exemptStart: true);

        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ROM'),
            filter: $filter,
        )));
        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ROM'),
            filter: $exempt,
        ));
        self::assertSame(Id\NodeId::list(['ZRH', 'MIL', 'ROM']), $path?->ids());
        self::assertSame('Zurich', $path->nodes[0]->props['name']);

        self::assertSame([], $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ROM'),
            weightProp: 'distanceKm',
            filter: $filter,
        )));
        self::assertSame([['ZRH', 'MIL', 'ROM']], array_map(static fn ($p) => Id\NodeId::values(...$p->ids()), $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ROM'),
            weightProp: 'distanceKm',
            filter: $exempt,
        ))));

        self::assertCount(0, $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('ZRH'),
            maxHops: 3,
            filter: $filter,
        )));
        self::assertSame(
            [['MIL', 1], ['ROM', 2]],
            self::hops($this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                from: Id\NodeId::of('ZRH'),
                maxHops: 3,
                filter: $exempt,
            ))),
        );
    }

    final public function testExemptStartOtherNodes(): void
    {
        $exempt = new Filter\PathFilter(nodes: [Filter\Condition::ne('closed', true)], exemptStart: true);

        // closed end
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('FRA'),
            to: Id\NodeId::of('ZRH'),
            filter: $exempt,
        )));
        // A zero-hop path ends at the start node.
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ZRH'),
            to: Id\NodeId::of('ZRH'),
            filter: $exempt,
        )));
        self::assertSame([], $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('FRA'),
            to: Id\NodeId::of('ZRH'),
            weightProp: 'distanceKm',
            filter: $exempt,
        )));

        // FRA>ZRH>MIL is shorter, but Zurich is exempt only as the start
        self::assertSame([['FRA', 'MUC', 'MIL']], array_map(static fn ($p) => Id\NodeId::values(...$p->ids()), $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('FRA'),
            to: Id\NodeId::of('MIL'),
            weightProp: 'distanceKm',
            limit: 5,
            filter: $exempt,
        ))));
        self::assertSame(Id\NodeId::list(['FRA', 'MUC', 'MIL']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('FRA'),
            to: Id\NodeId::of('MIL'),
            filter: $exempt,
        ))?->ids());
        self::assertNotContains('ZRH', $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('FRA'),
            maxHops: 3,
            filter: $exempt,
        ))->ids());
    }

    // --------------------------------------------------------- cheapestPaths

    final public function testCheapestPaths(): void
    {
        $paths = $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            limit: 3,
        ));

        self::assertSame(
            [['LON', 'BRU', 'FRA', 'MUC', 'VIE'], ['LON', 'BRU', 'FRA', 'MUC', 'PRG', 'VIE'], ['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']],
            array_map(static fn ($p) => Id\NodeId::values(...$p->ids()), $paths),
            // Without a filter, the search uses the toll road and the closed
            // Munich-Prague road.
        );
        self::assertEqualsWithDelta(1605, $paths[0]->weight, 0.001);
        self::assertEqualsWithDelta(1880, $paths[1]->weight, 0.001);
        self::assertEqualsWithDelta(1925, $paths[2]->weight, 0.001);
        self::assertNull($paths[0]->cost);
    }

    final public function testCheapestPathsLimit(): void
    {
        self::assertCount(1, $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            limit: 1,
        )));
    }

    final public function testCheapestPathsCostCap(): void
    {
        $paths = $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            costCap: new Algorithm\CheapestPaths\CostCap(prop: 'minutes', max: 1250),
            limit: 5,
        ));

        self::assertSame(
            [['LON', 'BRU', 'FRA', 'MUC', 'VIE'], ['LON', 'PAR', 'BRU', 'FRA', 'MUC', 'VIE']],
            array_map(static fn ($p) => Id\NodeId::values(...$p->ids()), $paths),
            // the 1,880 km route is shorter but takes 1,260 minutes
        );
        self::assertEqualsWithDelta(1060, $paths[0]->cost, 0.001);
        // the cap is inclusive
        self::assertEqualsWithDelta(1250, $paths[1]->cost, 0.001);
    }

    final public function testCheapestPathsFilter(): void
    {
        $paths = $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            limit: 5,
            filter: Source\DemoData::passable(),
        ));

        self::assertSame([['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']], array_map(static fn ($p) => Id\NodeId::values(...$p->ids()), $paths));
        self::assertEqualsWithDelta(1925, $paths[0]->weight, 0.001);
    }

    final public function testCheapestPathsFilterCostCap(): void
    {
        $paths = $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            costCap: new Algorithm\CheapestPaths\CostCap(prop: 'minutes', max: 1284),
            filter: Source\DemoData::passable(),
        ));

        // the only passable route needs 1,285 minutes
        self::assertSame([], $paths);
    }

    final public function testCheapestPathsNoWeight(): void
    {
        $this->store->upsertNode(Id\NodeId::of('IOM'), Props\NodeProps::of(['name' => 'Isle of Man']));
        // no distanceKm
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('IOM'), Props\EdgeProps::of(['open' => true]));

        self::assertSame([], $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('IOM'),
            weightProp: 'distanceKm',
            filter: new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]),
        )));
    }

    final public function testCheapestPathsNoRoute(): void
    {
        self::assertSame([], $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('VIE'),
            to: Id\NodeId::of('LON'),
            weightProp: 'distanceKm',
        )));
    }

    final public function testCheapestPathsSimple(): void
    {
        // creates cycles
        $this->store->connect(Id\NodeId::of('VIE'), Id\NodeId::of('LON'), Props\EdgeProps::of(['distanceKm' => 1, 'minutes' => 1, 'open' => true]));

        foreach ($this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            weightProp: 'distanceKm',
            limit: 100,
            filter: new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]),
        )) as $path) {
            self::assertSame($path->ids(), array_values(array_unique($path->ids())));
        }
    }

    // ------------------------------------------------------------- reachable

    final public function testReachable(): void
    {
        $rows = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('LON'),
            maxHops: 2,
        ));

        self::assertSame(
            [['BRU', 1], ['PAR', 1], ['AMS', 2], ['FRA', 2], ['LYS', 2]],
            self::hops($rows),
        );
        self::assertSame('Brussels', $rows->props(Id\NodeId::of('BRU'))['name']);
    }

    final public function testReachableFilter(): void
    {
        $rows = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('LON'),
            maxHops: 3,
            filter: Source\DemoData::passable(),
        ));

        self::assertSame(
            [['BRU', 1], ['AMS', 2], ['FRA', 2], ['BER', 3], ['MUC', 3]],
            self::hops($rows),
            // not Paris (the tunnel is tolled) nor Zurich (closed, and behind a
            // toll road)
        );
    }

    final public function testReachableDeadEnd(): void
    {
        self::assertCount(0, $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('ROM'),
        )));
    }

    final public function testReachableReverse(): void
    {
        $rows = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('ROM'),
            maxHops: 2,
            direction: Traversal\Direction::In,
        ));

        self::assertSame(
            [['MIL', 1, 'ROM'], ['VIE', 1, 'ROM'], ['LYS', 2, 'MIL'], ['MUC', 2, 'MIL'], ['PRG', 2, 'VIE'], ['ZRH', 2, 'MIL']],
            self::steps($rows),
            // Munich leads to Milan and to Vienna: via is the lower id
        );
        self::assertSame('Milan', $rows->props(Id\NodeId::of('MIL'))['name']);
    }

    final public function testReachableTerminals(): void
    {
        $rows = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('ROM'),
            maxHops: 4,
            direction: Traversal\Direction::In,
            terminals: new Filter\Terminals(Filter\Condition::eq('country', 'DE')),
        ));

        self::assertSame(
            [
                ['MIL', 1, 'ROM'], ['VIE', 1, 'ROM'],
                ['LYS', 2, 'MIL'], ['MUC', 2, 'MIL'], ['PRG', 2, 'VIE'], ['ZRH', 2, 'MIL'],
                ['BER', 3, 'PRG'], ['FRA', 3, 'ZRH'], ['PAR', 3, 'LYS'],
                ['LON', 4, 'PAR'],
            ],
            self::steps($rows),
            // the German cities are reached but not passed: not Amsterdam (only
            // via Berlin) nor Brussels, and Frankfurt via Zurich, not Munich
        );
    }

    final public function testReachableTerminalGroups(): void
    {
        $rows = $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('ROM'),
            maxHops: 4,
            direction: Traversal\Direction::In,
            terminals: Filter\Terminals::anyOf([Filter\Condition::eq('country', 'DE')], [Filter\Condition::eq('closed', true)]),
        ));

        self::assertSame(
            [
                ['MIL', 1, 'ROM'], ['VIE', 1, 'ROM'],
                ['LYS', 2, 'MIL'], ['MUC', 2, 'MIL'], ['PRG', 2, 'VIE'], ['ZRH', 2, 'MIL'],
                ['BER', 3, 'PRG'], ['PAR', 3, 'LYS'],
                ['LON', 4, 'PAR'],
            ],
            self::steps($rows),
            // Like testReachableStopsAtTerminals, but closed Zurich also stops
            // the search, and Frankfurt was reached only via Zurich (or
            // Munich).
        );
    }

    final public function testStartNotTerminal(): void
    {
        self::assertSame(
            [['MUC', 1, 'FRA'], ['ZRH', 1, 'FRA']],
            self::steps($this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                from: Id\NodeId::of('FRA'),
                maxHops: 1,
                terminals: new Filter\Terminals(Filter\Condition::eq('country', 'DE')),
            ))),
        );
    }

    // ----------------------------------------------------------- saved paths

    final public function testLoadPath(): void
    {
        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));

        self::assertNotNull($saved);
        self::assertSame(Id\PathId::of('grand-tour'), $saved->id);
        self::assertSame('Grand tour', $saved->props['name']);
        self::assertSame(['holiday', 'summer'], $saved->props['tags']);
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $saved->ids());
        self::assertSame('Amsterdam', $saved->nodes[2]->props['name']);
        self::assertCount(5, $saved->edges);
        self::assertSame(['BRU', 'AMS'], [$saved->edges[1]->id->from->id()->value, $saved->edges[1]->id->to->id()->value]);
        self::assertEquals(210, $saved->edges[1]->props['distanceKm']);
    }

    final public function testLoadPathEdgeChanges(): void
    {
        $this->store->connect(Id\NodeId::of('BRU'), Id\NodeId::of('AMS'), Props\EdgeProps::of(['minutes' => 99]));
        $this->store->savePath(Id\PathId::of('odd'), Id\NodeId::list(['ROM', 'LON']));

        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));
        self::assertNotNull($saved);
        $edge = $saved->edges[1]->props;
        self::assertEquals(99, $edge['minutes']);
        // merged, not replaced
        self::assertEquals(210, $edge['distanceKm']);

        $odd = $this->store->loadPath(Id\PathId::of('odd'));
        self::assertNotNull($odd);
        // key order is not part of the contract
        self::assertEquals(['from' => 'ROM', 'to' => 'LON', 'missing' => true], $odd->edges[0]->toArray());
    }

    final public function testSavePath(): void
    {
        $this->store->savePath(Id\PathId::of('grand-tour'), Id\NodeId::list(['LON', 'PAR']), Props\Props::of(['owner' => 'kim']));

        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));
        self::assertNotNull($saved);
        self::assertSame(Id\NodeId::list(['LON', 'PAR']), $saved->ids());
        self::assertSame('kim', $saved->props['owner']);
        self::assertSame('Grand tour', $saved->props['name']);
    }

    final public function testLoadPathUnknown(): void
    {
        self::assertNull($this->store->loadPath(Id\PathId::of('nope')));
    }

    // ----------------------------------------------------------- nodes

    final public function testLoadNode(): void
    {
        $loaded = $this->store->loadNode(Id\NodeId::of('AMS'));

        self::assertNotNull($loaded);
        self::assertSame('AMS', $loaded->node->id()->value);
        self::assertSame('Amsterdam', $loaded->props['name']);
        self::assertArrayNotHasKey('id', $loaded->props->toArray());
    }

    final public function testLoadNodeNoProps(): void
    {
        $this->store->upsertNode(Id\NodeId::of('BARE'), Props\NodeProps::of());

        $loaded = $this->store->loadNode(Id\NodeId::of('BARE'));
        self::assertNotNull($loaded);
        self::assertSame('BARE', $loaded->node->id()->value);
        self::assertSame([], $loaded->props->toArray());
    }

    final public function testLoadNodeUnknown(): void
    {
        self::assertNull($this->store->loadNode(Id\NodeId::of('nope')));
    }

    final public function testNodesProps(): void
    {
        self::assertEqualsCanonicalizing(['BER', 'FRA', 'MUC'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'])));
        self::assertSame(['BER'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE', 'name' => 'Berlin'])));
        self::assertEqualsCanonicalizing(['AMS', 'BCN', 'CPH'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['port' => true])));
        // a number is a number
        self::assertSame(['AMS'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['population' => 920_000.0])));
        // but true is not 1
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(['port' => 1])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'de'])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(['nope' => 'DE'])));
        self::assertCount(16, $this->nodeIds(new Filter\Criteria\NodeCriteria()));
    }

    /**
     * A limit alone (the storage can apply the limit), and a limit with
     * property tests.
     */
    final public function testNodesLimit(): void
    {
        self::assertCount(2, $this->nodeIds(new Filter\Criteria\NodeCriteria(limit: 2)));
        self::assertCount(16, $this->nodeIds(new Filter\Criteria\NodeCriteria(limit: 100)));
        $german = $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'], limit: 2));
        self::assertCount(2, $german);
        self::assertSame([], array_diff($german, ['BER', 'FRA', 'MUC']));
        self::assertCount(3, $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'], limit: 5)));
    }

    final public function testNodesIds(): void
    {
        self::assertEqualsCanonicalizing(['LON', 'PAR'], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['LON', 'PAR', 'NOPE', 'LON']))));
        self::assertSame(['PAR'], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['LON', 'PAR']), props: ['country' => 'FR'])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: [])));
        self::assertCount(1, $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['LON', 'PAR']), limit: 1)));

        $this->store->upsertNode(Id\NodeId::of('123'), Props\NodeProps::of());
        self::assertSame(['123'], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['123']))));
    }

    final public function testNodesConditions(): void
    {
        self::assertEqualsCanonicalizing(['BER', 'LON', 'PAR', 'ROM'], $this->nodeIds(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::gt('population', 2_000_000)])));
        self::assertEqualsCanonicalizing(['BCN', 'MIL', 'ROM'], $this->nodeIds(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::in('country', ['IT', 'ES'])])));
        self::assertEqualsCanonicalizing(['MIL'], $this->nodeIds(new Filter\Criteria\NodeCriteria(props: ['country' => 'IT'], conditions: [Filter\Condition::lt('population', 2_000_000)])));
        self::assertCount(15, $this->nodeIds(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::ne('closed', true)])));
        self::assertEqualsCanonicalizing(['LON', 'PAR'], $this->nodeIds(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::in('id', ['LON', 'PAR', 'NOPE'])])));
    }

    final public function testNodesTextMatch(): void
    {
        // a value that is not a string never matches, and is not an error
        $this->store->upsertNode(Id\NodeId::of('NUM'), Props\NodeProps::of(['name' => 42]));
        $this->store->upsertNode(Id\NodeId::of('LIST'), Props\NodeProps::of(['name' => ['Berlin']]));

        self::assertEqualsCanonicalizing(['BCN', 'BER', 'BRU'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'B')])));
        self::assertEqualsCanonicalizing(['BCN', 'VIE'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::endsWith('name', 'na')])));
        self::assertEqualsCanonicalizing(['BCN', 'PAR', 'WAW'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::contains('name', 'ar')])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'lon')])));
        self::assertSame(['LON'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'lon', ignoreCase: true)])));
        self::assertSame(['BCN'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'B'), Filter\TextMatch::contains('name', 'CEL', ignoreCase: true)])));
        self::assertSame(['BER'], $this->nodeIds(new Filter\Criteria\NodeCriteria(props: ['country' => 'DE'], text: [Filter\TextMatch::startsWith('name', 'B')])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', '4')])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::contains('population', '0')])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::contains('nope', '')])));
    }

    final public function testNodesPaging(): void
    {
        self::assertSame(['AMS', 'BCN', 'BER'], $this->nodeIds(new Filter\Criteria\NodeCriteria(offset: 0, limit: 3)));
        self::assertSame(['BRU', 'CPH', 'FRA'], $this->nodeIds(new Filter\Criteria\NodeCriteria(offset: 3, limit: 3)));
        self::assertSame(['WAW', 'ZRH'], $this->nodeIds(new Filter\Criteria\NodeCriteria(offset: 14)));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(offset: 16)));
        self::assertSame(['FRA', 'MUC'], $this->nodeIds(new Filter\Criteria\NodeCriteria(props: ['country' => 'DE'], offset: 1)));
        self::assertSame(['BCN'], $this->nodeIds(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'B')], offset: 0, limit: 1)));
        self::assertSame(['LON', 'PAR'], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['PAR', 'LON', 'AMS']), offset: 1)));
    }

    /**
     * Every capability at once.
     */
    final public function testNodesCapabilities(): void
    {
        self::assertSame(['BRU', 'FRA'], $this->nodeIds(new Filter\Criteria\NodeCriteria(
            ids: Id\NodeId::list(['BRU', 'FRA', 'MUC', 'PAR', 'NOPE']),
            conditions: [Filter\Condition::lt('population', 1_400_000)],
            text: [Filter\TextMatch::contains('name', 'R', ignoreCase: true)],
            limit: 2,
            offset: 0,
        )));
        self::assertSame(['FRA'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'], Id\NodeId::list(['BER', 'FRA', 'MUC']), offset: 1, limit: 1)));
    }

    /**
     * Tests on node edges: in or out, any or none, with Conditions on the edge
     * (a missing property is null).
     */
    final public function testNodesEdges(): void
    {
        self::assertSame(['PRG'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::in([Filter\Condition::eq('open', false)])])));
        self::assertSame(['MUC'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::out([Filter\Condition::eq('open', false)])])));
        self::assertSame(['PAR'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::in([Filter\Condition::eq('via', 'Channel Tunnel')])])));
        self::assertCount(15, $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::in()])));
        self::assertSame(['LON'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::noneIn()])));
        self::assertEqualsCanonicalizing(['BCN', 'CPH', 'ROM', 'WAW'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::noneOut()])));
        // every edge in is a toll road, or there is none: an edge without
        // `toll` would pass `!=`
        self::assertEqualsCanonicalizing(['BCN', 'LON', 'LYS', 'MIL', 'PAR', 'ROM', 'ZRH'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::noneIn([Filter\Condition::ne('toll', true)])])));
        // an edge in over 500 km, `via` other than the Great Belt Bridge or
        // without `via`: Lyon to Barcelona
        self::assertSame(['BCN'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['port' => true], edges: [Filter\EdgeExists::in([Filter\Condition::ne('via', 'Great Belt Bridge'), Filter\Condition::gt('distanceKm', 500)])])));
        self::assertSame([], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['PAR', 'BRU']), edges: [Filter\EdgeExists::noneIn()])));
        self::assertSame(['LON'], $this->nodeIds(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['LON', 'PAR']), edges: [Filter\EdgeExists::noneIn()])));
    }

    /**
     * Paging applies after the edge tests, not before.
     */
    final public function testNodesEdgesPaging(): void
    {
        $longIn = Filter\EdgeExists::in([Filter\Condition::gt('distanceKm', 600)]);
        self::assertSame(['BCN', 'BER', 'CPH', 'ROM', 'WAW'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [$longIn], offset: 0)));
        self::assertSame(['CPH'], $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [$longIn, Filter\EdgeExists::noneOut()], offset: 1, limit: 1)));
        self::assertCount(2, $this->nodeIds(new Filter\Criteria\NodeCriteria(edges: [Filter\EdgeExists::noneOut()], limit: 2)));
        self::assertSame(['FRA'], $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'], edges: [Filter\EdgeExists::in([Filter\Condition::eq('toll', false)])], offset: 1, limit: 1)));
    }

    final public function testNodesCustomCriteria(): void
    {
        self::assertSame(['MUC'], $this->nodeIds(new Tests\Fixture\AnyNodeCriteria(['country' => 'DE'], Id\NodeId::list(['MUC', 'PAR']), [Filter\Condition::gt('population', 1)], [Filter\TextMatch::endsWith('name', 'h')], offset: 0, limit: 5)));
    }

    final public function testNodesInvalidLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // at the call, not at the first read
        $this->store->nodes(new class implements Filter\Criteria\NodeCriteriaInterface {
            public array $props = [];
            public ?int $limit = 0;
            public ?string $class = null;
        });
    }

    final public function testNodesClass(): void
    {
        // the class skips no node: the same nodes, with each node checked
        self::assertSame($this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'])), $this->nodeIds(new Filter\Criteria\NodeCriteria(['country' => 'DE'], class: Node\Node::class)));
    }

    final public function testNodesInvalidClass(): void
    {
        $nodes = $this->store->nodes(new Filter\Criteria\NodeCriteria(ids: Id\NodeId::list(['LON']), class: Source\FileSystem\FileNodeInterface::class));

        $this->expectException(\UnexpectedValueException::class);
        // on read: the node factory builds each node when the node is read
        foreach ($nodes as $_) {
        }
    }

    /**
     * @return list<string>
     *   in the order nodes() gives
     */
    private function nodeIds(Filter\Criteria\NodeCriteriaInterface $criteria): array
    {
        $ids = [];
        foreach ($this->store->nodes($criteria) as $node => $_) {
            $ids[] = $node->id()->value;
        }

        return $ids;
    }

    final public function testSavePathInvalid(): void
    {
        foreach ([['LON', 'NOPE'], ['LON']] as $ids) {
            try {
                $this->store->savePath(Id\PathId::of('bad'), Id\NodeId::list($ids));
                self::fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertNull($this->store->loadPath(Id\PathId::of('bad')));
    }

    // ----------------------------------------------------------- edges()
    // criteria

    final public function testEdgesProps(): void
    {
        self::assertSame(['MUC>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['open' => false])));
        self::assertEqualsCanonicalizing(['AMS>BER', 'BER>CPH', 'BER>PRG', 'BRU>AMS', 'BRU>FRA', 'FRA>MUC', 'LON>BRU', 'PRG>VIE', 'PRG>WAW'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => false, 'open' => true])));
        // a number is a number
        self::assertEqualsCanonicalizing(['BRU>FRA', 'FRA>ZRH'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['distanceKm' => 400.0])));
        // but true is not 1
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => 1])));
        self::assertSame(['LON>PAR'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['via' => 'Channel Tunnel'])));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['nope' => true])));
        self::assertCount(23, $this->edgeKeys(new Filter\Criteria\EdgeCriteria()));
    }

    /**
     * A limit alone (the storage can apply the limit), and a limit with
     * property tests.
     */
    final public function testEdgesLimit(): void
    {
        self::assertCount(2, $this->edgeKeys(new Filter\Criteria\EdgeCriteria(limit: 2)));
        self::assertCount(23, $this->edgeKeys(new Filter\Criteria\EdgeCriteria(limit: 100)));
        self::assertSame(['MUC>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['open' => false], limit: 5)));
        $free = $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => false], limit: 3));
        self::assertCount(3, $free);
        self::assertSame([], array_diff($free, ['AMS>BER', 'BER>CPH', 'BER>PRG', 'BRU>AMS', 'BRU>FRA', 'FRA>MUC', 'LON>BRU', 'MUC>PRG', 'PRG>VIE', 'PRG>WAW']));
    }

    final public function testEdgesIds(): void
    {
        $ids = [self::edge('LON', 'PAR'), self::edge('PAR', 'LON'), self::edge('MUC', 'PRG'), self::edge('LON', 'NOPE'), self::edge('LON', 'PAR')];
        self::assertEqualsCanonicalizing(['LON>PAR', 'MUC>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: $ids)));
        self::assertSame(['LON>PAR'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['open' => true], ids: $ids)));
        self::assertCount(1, $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: $ids, limit: 1)));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: [])));
    }

    final public function testEdgesEnds(): void
    {
        self::assertEqualsCanonicalizing(['LON>BRU', 'LON>PAR', 'PAR>BRU', 'PAR>LYS'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: Id\NodeId::list(['LON', 'PAR', 'NOPE']))));
        self::assertEqualsCanonicalizing(['LYS>MIL', 'MUC>MIL', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(to: Id\NodeId::list(['MIL']))));
        self::assertEqualsCanonicalizing(['MUC>PRG', 'MUC>VIE'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: Id\NodeId::list(['MUC']), to: Id\NodeId::list(['VIE', 'PRG', 'ROM']))));
        self::assertEqualsCanonicalizing(['BER>CPH', 'BER>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: Id\NodeId::list(['BER']), conditions: [Filter\Condition::lt('distanceKm', 500)])));
        self::assertSame(['LON>PAR'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: [self::edge('LON', 'PAR'), self::edge('PAR', 'BRU')], from: Id\NodeId::list(['LON']))));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: Id\NodeId::list(['ROM']))));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(to: Id\NodeId::list(['NOPE']))));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: [])));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(to: [])));
    }

    final public function testEdgesConditions(): void
    {
        self::assertEqualsCanonicalizing(['AMS>BER', 'AMS>CPH', 'PRG>WAW', 'VIE>ROM'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(conditions: [Filter\Condition::gt('distanceKm', 650)])));
        self::assertEqualsCanonicalizing(['BRU>AMS', 'PAR>BRU', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(conditions: [Filter\Condition::lt('minutes', 200)])));
        self::assertSame(['MUC>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(conditions: [Filter\Condition::ne('open', true)])));
        self::assertEqualsCanonicalizing(['BRU>AMS', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(conditions: [Filter\Condition::in('distanceKm', [210, 280])])));
        self::assertEqualsCanonicalizing(['PAR>BRU', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => true], conditions: [Filter\Condition::lt('minutes', 200)])));
    }

    final public function testEdgesTextMatch(): void
    {
        $this->addOddVias();

        self::assertEqualsCanonicalizing(['AMS>CPH', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::startsWith('via', 'G')])));
        self::assertEqualsCanonicalizing(['LON>PAR', 'LYS>MIL', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::endsWith('via', 'Tunnel')])));
        self::assertEqualsCanonicalizing(['BER>CPH', 'LON>BRU'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::contains('via', 'ferry')])));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::contains('via', 'FERRY')])));
        self::assertEqualsCanonicalizing(['BER>CPH', 'LON>BRU'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::contains('via', 'FERRY', ignoreCase: true)])));
        self::assertSame(['LYS>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(to: Id\NodeId::list(['MIL']), text: [Filter\TextMatch::startsWith('via', 'F'), Filter\TextMatch::endsWith('via', 'tunnel', ignoreCase: true)])));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::startsWith('via', '4')])));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(text: [Filter\TextMatch::contains('distanceKm', '4')])));
    }

    final public function testEdgesPaging(): void
    {
        self::assertSame(['AMS>BER', 'AMS>CPH', 'BER>CPH'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(limit: 3, offset: 0)));
        self::assertSame(['BER>PRG', 'BER>WAW', 'BRU>AMS'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(limit: 3, offset: 3)));
        self::assertSame(['VIE>ROM', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(offset: 21)));
        self::assertSame([], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(offset: 23)));
        self::assertSame(['LYS>MIL', 'MUC>MIL', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(to: Id\NodeId::list(['MIL']), offset: 0)));
        self::assertSame(['MUC>PRG', 'MUC>VIE'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(from: Id\NodeId::list(['MUC']), offset: 1)));
        self::assertSame(['BER>CPH', 'BER>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => false], limit: 2, offset: 1)));
        self::assertSame(['LON>PAR', 'MUC>VIE'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: [self::edge('MUC', 'VIE'), self::edge('AMS', 'BER'), self::edge('LON', 'PAR')], offset: 1)));
    }

    /**
     * Every capability at once.
     */
    final public function testEdgesCapabilities(): void
    {
        self::assertSame(['BER>PRG', 'FRA>MUC'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(
            from: Id\NodeId::list(['BER', 'FRA', 'MUC']),
            conditions: [Filter\Condition::lt('distanceKm', 420)],
            limit: 2,
            offset: 0,
        )));
        self::assertEqualsCanonicalizing(['LYS>MIL', 'ZRH>MIL'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(['toll' => true], to: Id\NodeId::list(['MIL', 'ROM']), text: [Filter\TextMatch::endsWith('via', 'Tunnel')])));
        self::assertSame(['MUC>PRG'], $this->edgeKeys(new Filter\Criteria\EdgeCriteria(ids: [self::edge('MUC', 'PRG'), self::edge('MUC', 'VIE')], conditions: [Filter\Condition::eq('open', false)])));
    }

    final public function testEdgesCustomCriteria(): void
    {
        self::assertSame(['LON>PAR', 'ZRH>MIL'], $this->edgeKeys(new Tests\Fixture\AnyEdgeCriteria(
            ['open' => true],
            [self::edge('LON', 'PAR'), self::edge('MUC', 'PRG'), self::edge('ZRH', 'MIL')],
            Id\NodeId::list(['LON', 'ZRH']),
            Id\NodeId::list(['PAR', 'MIL']),
            [Filter\Condition::gt('distanceKm', 1)],
            [Filter\TextMatch::endsWith('via', 'Tunnel')],
            limit: 5,
            offset: 0,
        )));
    }

    final public function testEdgesInvalidLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // at the call, not at the first read
        $this->store->edges(new class implements Filter\Criteria\EdgeCriteriaInterface {
            public array $props = [];
            public ?int $limit = 0;
        });
    }

    /**
     * Edges with a `via` that is not a string: a number, and a list.
     *
     * A text match never matches these edges, and does not fail.
     */
    private function addOddVias(): void
    {
        $this->store->upsertNode(Id\NodeId::of('NUM'), Props\NodeProps::of());
        $this->store->upsertNode(Id\NodeId::of('LIST'), Props\NodeProps::of());
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('NUM'), Props\EdgeProps::of(['via' => 42]));
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('LIST'), Props\EdgeProps::of(['via' => ['Gotthard Tunnel']]));
    }

    /**
     * @return list<string>
     *   each edge as "from>to", in the order edges() gives
     */
    private function edgeKeys(Filter\Criteria\EdgeCriteriaInterface $criteria): array
    {
        $keys = [];
        foreach ($this->store->edges($criteria) as $edge => $props) {
            $keys[] = "{$edge->from->id()->value}>{$edge->to->id()->value}";
        }

        return $keys;
    }

    // ---------------------------------------------------------------- writes

    final public function testUpsertNode(): void
    {
        $this->store->upsertNode(Id\NodeId::of('BRU'), Props\NodeProps::of(['region' => 'Brussels-Capital']));

        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));
        self::assertNotNull($saved);
        $brussels = $saved->nodes[1]->props;
        self::assertSame('Brussels', $brussels['name']);
        self::assertSame('Brussels-Capital', $brussels['region']);
    }

    final public function testConnectUnknownNode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('NOPE'), Props\EdgeProps::of(['distanceKm' => 1]));
    }

    final public function testNoProps(): void
    {
        $this->store->upsertNode(Id\NodeId::of('NEW'), Props\NodeProps::of());
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('NEW'), Props\EdgeProps::of());
        $this->store->connect(Id\NodeId::of('LON'), Id\NodeId::of('NEW'), Props\EdgeProps::of());

        self::assertSame(1, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('NEW'),
        ))?->hops());
    }

    final public function testIdCaseAndNumeric(): void
    {
        $this->store->upsertNode(Id\NodeId::of('lon'), Props\NodeProps::of());
        $this->store->upsertNode(Id\NodeId::of('123'), Props\NodeProps::of());
        $this->store->connect(Id\NodeId::of('lon'), Id\NodeId::of('123'), Props\EdgeProps::of());

        self::assertSame(Id\NodeId::list(['lon', '123']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('lon'),
            to: Id\NodeId::of('123'),
        ))?->ids());
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('lon'),
            to: Id\NodeId::of('VIE'),
        )));
    }

    final public function testImport(): void
    {
        $this->store->import(
            Node\Nodes::fromArray(['A' => ['name' => 'Alpha'], 'B' => [], 'C' => ['name' => 'Charlie'], 'LON' => ['region' => 'Greater London']]),
            Tests\Fixture\Edges::of([['A', 'B', ['distanceKm' => 5, 'open' => true]], ['B', 'C'], ['B', 'C', ['distanceKm' => 7]], ['LON', 'A', ['distanceKm' => 1]]]),
        );

        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('C'),
        ));
        self::assertSame(Id\NodeId::list(['LON', 'A', 'B', 'C']), $path?->ids());
        // merged into the existing node
        self::assertSame('London', $path->nodes[0]->props['name']);
        self::assertSame('Greater London', $path->nodes[0]->props['region']);
        self::assertSame('Alpha', $path->nodes[1]->props['name']);
        // the duplicate edge merged
        self::assertEquals(7, $path->edges[2]->props['distanceKm']);
        self::assertEquals(5, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('A'),
            to: Id\NodeId::of('B'),
        ))?->edges[0]->props['distanceKm']);
    }

    final public function testImportChunks(): void
    {
        $nodes = [];
        $edges = [];
        for ($i = 0; $i < 1300; $i++) {
            $nodes["N{$i}"] = 1 === $i % 2 ? ['n' => $i] : [];
            if ($i > 0) {
                $edges[] = ['N' . ($i - 1), "N{$i}", ['distanceKm' => 1]];
            }
        }
        $this->store->import(Node\Nodes::fromArray($nodes), Tests\Fixture\Edges::of($edges));

        self::assertSame(3, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('N0'),
            to: Id\NodeId::of('N3'),
        ))?->hops());
        // across the first chunk boundary
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('N498'),
            to: Id\NodeId::of('N502'),
        ))?->hops());
        // and the second
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('N996'),
            to: Id\NodeId::of('N1000'),
        ))?->hops());
        // the final partial chunk
        self::assertSame(3, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('N1296'),
            to: Id\NodeId::of('N1299'),
        ))?->hops());
        self::assertCount(10, $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('N1'),
            maxHops: 10,
        )));
    }

    final public function testImportDuplicates(): void
    {
        $nodes = (static function (): \Generator {
            yield new Node\Node(Id\NodeId::of('D1')) => Props\NodeProps::of(['v' => 1, 'keep' => true]);
            yield new Node\Node(Id\NodeId::of('D2')) => Props\NodeProps::of();
            // the same node again
            yield new Node\Node(Id\NodeId::of('D1')) => Props\NodeProps::of(['v' => 2]);
        })();
        $this->store->import($nodes, Tests\Fixture\Edges::of([
            ['D1', 'D2', ['w' => 10, 'open' => true]],
            // the same edge again
            ['D1', 'D2', ['w' => 20]],
        ]));

        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('D1'),
            to: Id\NodeId::of('D2'),
        ));
        self::assertNotNull($path);
        self::assertEquals(2, $path->nodes[0]->props['v']);
        // merged, not replaced
        self::assertTrue($path->nodes[0]->props['keep']);
        self::assertEquals(20, $path->edges[0]->props['w']);
        self::assertTrue($path->edges[0]->props['open']);
    }

    /**
     * Importing an edge that is already stored merges the edge props.
     *
     * Every imported edge is already stored, so the import adds no edge.
     */
    final public function testImportExistingEdges(): void
    {
        $edges = $this->adapter->counts()->edges();
        $this->store->import(Node\Nodes::fromArray([]), Tests\Fixture\Edges::of([
            ['LON', 'PAR', ['distanceKm' => 1, 'reimported' => true]],
            ['PAR', 'LYS', ['minutes' => 1]],
        ]));

        self::assertSame($edges, $this->adapter->counts()->edges());
        $lonPar = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('PAR'),
        ))?->edges[0]->props;
        self::assertNotNull($lonPar);
        self::assertEquals(1, $lonPar['distanceKm']);
        self::assertTrue($lonPar['reimported']);
        // kept from the stored edge
        self::assertEquals(330, $lonPar['minutes']);
        self::assertSame('Channel Tunnel', $lonPar['via']);
        $parLys = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('PAR'),
            to: Id\NodeId::of('LYS'),
        ))?->edges[0]->props;
        self::assertNotNull($parLys);
        self::assertEquals(1, $parLys['minutes']);
        self::assertEquals(465, $parLys['distanceKm']);
    }

    final public function testImportUnknownNode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->import(Node\Nodes::fromArray(['A' => []]), Tests\Fixture\Edges::of([['A', 'NOPE', ['distanceKm' => 1]]]));
    }

    final public function testImportInvalidProps(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->import(Node\Nodes::fromArray(['A' => ['id' => 'X']]));
    }

    // --------------------------------------------------------------- deletes

    final public function testDeleteNode(): void
    {
        // also fills any graph cache
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->hops());

        self::assertTrue($this->store->deleteNode(Id\NodeId::of('MUC')));

        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('MUC'),
            to: Id\NodeId::of('MUC'),
        )));
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->ids());
        self::assertSame([['ZRH', 1]], self::hops($this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('FRA'),
            maxHops: 1,
        ))));
        self::assertFalse($this->store->deleteNode(Id\NodeId::of('MUC')));

        // a node with the same id is a new node: the old edges are gone, not
        // hidden
        $this->store->upsertNode(Id\NodeId::of('MUC'), Props\NodeProps::of());
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('FRA'),
            to: Id\NodeId::of('MUC'),
        )));
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('MUC'),
            to: Id\NodeId::of('VIE'),
        )));
    }

    final public function testDeleteNodeUnknown(): void
    {
        self::assertFalse($this->store->deleteNode(Id\NodeId::of('NOPE')));
    }

    final public function testDeleteNodeOnPath(): void
    {
        try {
            $this->store->deleteNode(Id\NodeId::of('BER'));
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('grand-tour', $e->getMessage());
        }

        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $this->store->loadPath(Id\PathId::of('grand-tour'))?->ids());
        // nothing was deleted
        self::assertSame(1, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('AMS'),
            to: Id\NodeId::of('BER'),
        ))?->hops());

        self::assertTrue($this->store->deletePath(Id\PathId::of('grand-tour')));
        self::assertTrue($this->store->deleteNode(Id\NodeId::of('BER')));
    }

    final public function testDisconnect(): void
    {
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->hops());

        self::assertTrue($this->store->disconnect(Id\NodeId::of('MUC'), Id\NodeId::of('VIE')));

        self::assertSame(5, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->hops());
        // both nodes stay
        self::assertSame(Id\NodeId::list(['MUC']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('MUC'),
            to: Id\NodeId::of('MUC'),
        ))?->ids());
        self::assertSame(Id\NodeId::list(['VIE']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('VIE'),
            to: Id\NodeId::of('VIE'),
        ))?->ids());
        self::assertSame(Id\NodeId::list(['MUC', 'PRG', 'VIE']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('MUC'),
            to: Id\NodeId::of('VIE'),
        ))?->ids());
        self::assertFalse($this->store->disconnect(Id\NodeId::of('MUC'), Id\NodeId::of('VIE')));
        // edges are directed: only PRG > VIE exists
        self::assertFalse($this->store->disconnect(Id\NodeId::of('VIE'), Id\NodeId::of('PRG')));
        self::assertFalse($this->store->disconnect(Id\NodeId::of('LON'), Id\NodeId::of('NOPE')));

        // connecting again starts with no properties, not the properties of the
        // deleted edge
        $this->store->connect(Id\NodeId::of('MUC'), Id\NodeId::of('VIE'), Props\EdgeProps::of(['minutes' => 1]));
        $edge = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('MUC'),
            to: Id\NodeId::of('VIE'),
        ))?->edges[0];
        self::assertEquals(1, $edge?->props['minutes']);
        self::assertFalse($edge?->props->has('distanceKm'));
    }

    final public function testDisconnectOnPath(): void
    {
        self::assertTrue($this->store->disconnect(Id\NodeId::of('BRU'), Id\NodeId::of('AMS')));

        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));
        self::assertNotNull($saved);
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $saved->ids());
        self::assertEquals(['from' => 'BRU', 'to' => 'AMS', 'missing' => true], $saved->edges[1]->toArray());
    }

    final public function testDeletePath(): void
    {
        self::assertTrue($this->store->deletePath(Id\PathId::of('grand-tour')));

        self::assertNull($this->store->loadPath(Id\PathId::of('grand-tour')));
        self::assertFalse($this->store->deletePath(Id\PathId::of('grand-tour')));
        self::assertFalse($this->store->deletePath(Id\PathId::of('nope')));
        self::assertSame(4, $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->hops());

        // saving the path again starts with no properties, not the properties
        // of the deleted path
        $this->store->savePath(Id\PathId::of('grand-tour'), Id\NodeId::list(['LON', 'PAR']));
        $saved = $this->store->loadPath(Id\PathId::of('grand-tour'));
        self::assertNotNull($saved);
        self::assertSame(Id\NodeId::list(['LON', 'PAR']), $saved->ids());
        self::assertFalse($saved->props->has('owner'));
    }

    final public function testImportAfterDelete(): void
    {
        $this->store->deleteNode(Id\NodeId::of('MUC'));
        $this->store->disconnect(Id\NodeId::of('LON'), Id\NodeId::of('PAR'));

        // enough rows for bulk loaders to use bulk mode, which recreates the
        // deleted node and edge
        $nodes = ['MUC' => ['name' => 'Munich again']];
        $edges = [['LON', 'PAR', ['distanceKm' => 1]], ['FRA', 'MUC'], ['MUC', 'VIE']];
        for ($i = 0; $i < 200; $i++) {
            $nodes["X{$i}"] = ['n' => $i];
            $edges[] = ['MUC', "X{$i}"];
        }
        $this->store->import(Node\Nodes::fromArray($nodes), Tests\Fixture\Edges::of($edges));

        $path = $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ));
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'FRA', 'MUC', 'VIE']), $path?->ids());
        self::assertSame('Munich again', $path->nodes[3]->props['name']);
        self::assertFalse($path->edges[2]->props->has('distanceKm'));
        self::assertEquals(['distanceKm' => 1, 'from' => 'LON', 'to' => 'PAR'], $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('PAR'),
        ))?->edges[0]->toArray());
        // MUC and ZRH, then VIE, the 200 new nodes and MIL (via ZRH, not the
        // deleted MUC > MIL)
        self::assertCount(204, $this->store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('FRA'),
            maxHops: 2,
        )));
    }

    /**
     * A property name that is not a plain identifier works in writes, filters
     * and algorithms, or the adapter rejects the name in each of them.
     */
    #[DataProvider('unusualPropertyNames')]
    final public function testUnusualPropertyName(string $name): void
    {
        [$a, $b] = [Id\NodeId::of('U1'), Id\NodeId::of('U2')];
        $writes = [
            fn () => $this->store->upsertNode($a, Props\NodeProps::of([$name => 'x'])),
            fn () => $this->store->upsertNode($b, Props\NodeProps::of([$name => 'x'])),
            fn () => $this->store->connect($a, $b, Props\EdgeProps::of([$name => 2])),
            fn () => $this->store->savePath(Id\PathId::of('unusual'), [$a, $b], Props\Props::of([$name => 'p'])),
        ];
        $reads = [
            fn () => Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(conditions: [Filter\Condition::eq($name, 'x')])))->ids(),
            fn () => Node\Nodes::of($this->store->nodes(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith($name, 'x')])))->ids(),
            fn () => self::ends($this->store->edges(new Filter\Criteria\EdgeCriteria(conditions: [Filter\Condition::eq($name, 2)]))),
            fn () => array_map(static fn (Traversal\Path $p): array => $p->ids(), $this->store->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                from: $a,
                to: $b,
                weightProp: $name,
                costCap: new Algorithm\CheapestPaths\CostCap(prop: $name, max: 5),
            ))),
            fn () => $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $a,
                to: $b,
                filter: new Filter\PathFilter(edges: [Filter\Condition::eq($name, 2)]),
            ))?->ids(),
        ];

        if (in_array($name, static::unsupportedPropertyNames(), true)) {
            $this->store->upsertNode($a, Props\NodeProps::of());
            $this->store->upsertNode($b, Props\NodeProps::of());
            foreach ([...$writes, ...$reads] as $i => $call) {
                try {
                    $call();
                    self::fail("Call {$i} accepted the name");
                } catch (Props\UnsupportedPropertyNameException $e) {
                    self::assertSame($name, $e->name);
                }
            }

            return;
        }

        foreach ($writes as $write) {
            $write();
        }
        $this->persist($this->adapter);
        self::assertSame([$name => 'x'], $this->store->loadNode($a)?->props->toArray());
        self::assertSame(2, iterator_to_array($this->store->edges(new Filter\Criteria\EdgeCriteria(ids: [Edge\Edge::of(new Node\Node($a), new Node\Node($b))])), false)[0][$name] ?? null);
        self::assertSame('p', $this->store->loadPath(Id\PathId::of('unusual'))?->props[$name]);
        self::assertEqualsCanonicalizing([$a, $b], $reads[0]());
        self::assertEqualsCanonicalizing([$a, $b], $reads[1]());
        self::assertSame([[$a, $b]], $reads[2]());
        self::assertSame([[$a, $b]], $reads[3]());
        self::assertSame([$a, $b], $reads[4]());
    }

    /**
     * @return iterable<string, array{string}>
     */
    final public static function unusualPropertyNames(): iterable
    {
        yield 'dash' => ['a-b'];
        yield 'space' => ['a b'];
        yield 'dot' => ['a.b'];
        yield 'leading digit' => ['1a'];
        yield 'backtick' => ['a`b'];
        yield 'bar' => ['a|b'];
        yield 'quotes' => ['a\'b"c'];
        yield 'unicode' => ['café'];
        yield 'injection' => ['a}) DETACH DELETE n //'];
    }

    /**
     * @param array<string,mixed> $props
     */
    #[DataProvider('badProps')]
    final public function testInvalidProps(array $props): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->upsertNode(Id\NodeId::of('LON'), Props\NodeProps::of($props));
    }

    /**
     * @return iterable<string, array{array<string,mixed>}>
     */
    final public static function badProps(): iterable
    {
        yield 'reserved key' => [['id' => 'X']];
        yield 'empty key' => [['' => 1]];
        yield 'nested map' => [['a' => ['b' => 1]]];
        yield 'null value' => [['a' => null]];
        yield 'mixed-type list' => [['a' => [1, 'x']]];
    }
}
