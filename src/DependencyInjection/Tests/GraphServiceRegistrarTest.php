<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Tests GraphServiceRegistrar on a bare ContainerBuilder.
 *
 * The container has no bundle and no config, the same as in the Drupal module.
 */
#[CoversClass(DependencyInjection\GraphServiceRegistrar::class)]
final class GraphServiceRegistrarTest extends TestCase
{
    /**
     * @param array<string, string> $dsns
     * @param array<string, string> $namespaces
     */
    private static function compiled(array $dsns, mixed $default = null, ?\Closure $before = null, array $namespaces = [], ?string $defaultNamespace = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $before?->__invoke($container);
        DependencyInjection\GraphServiceRegistrar::register($container, $dsns, $default, $namespaces, $defaultNamespace);
        $ids = [
            DependencyInjection\GraphServiceRegistrar::ADAPTERS,
            DependencyInjection\GraphServiceRegistrar::SOURCES,
            AdapterGraphStore::class,
        ];
        foreach ($ids as $id) {
            $container->getDefinition($id)->setPublic(true);
        }
        $container->getAlias(GraphStoreInterface::class)->setPublic(true);
        $container->compile(resolveEnvPlaceholders: true);

        return $container;
    }

    private static function dir(): string
    {
        return sys_get_temp_dir() . '/graph-registrar-test';
    }

    /**
     * The store uses the first connection unless a default is named.
     */
    public function testDefaultConnection(): void
    {
        $dsns = ['sqlite' => 'sqlite:///:memory:', 'file' => 'file://' . self::dir()];

        $store = self::compiled($dsns)->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $store->adapter);
        self::assertSame('sqlite', $store->connection);

        $store = self::compiled($dsns, 'file')->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $store->adapter);
        self::assertSame('file', $store->connection);
    }

    /**
     * A default connection name with spaces is trimmed for the adapter and the store.
     */
    public function testDefaultConnectionTrimmed(): void
    {
        $store = self::compiled(['sqlite' => 'sqlite:///:memory:', 'file' => 'file://' . self::dir()], ' file ')->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $store->adapter);
        self::assertSame('file', $store->connection);
    }

    /**
     * An env placeholder default chooses the adapter and the store connection name.
     *
     * Regression test: a blank env value used the first connection adapter but
     * the store connection name was '', and a value with spaces was not
     * trimmed for the store connection name.
     */
    public function testDefaultConnectionEnv(): void
    {
        $dsns = ['sqlite' => 'sqlite:///:memory:', 'file' => 'file://' . self::dir()];
        $cases = [
            '' => ['sqlite', Doctrine\SqlAdapter::class],
            ' ' => ['sqlite', Doctrine\SqlAdapter::class],
            ' file ' => ['file', Adapter\File\FileAdapter::class],
        ];
        try {
            foreach ($cases as $value => [$connection, $class]) {
                $_SERVER['GRAPH_REGISTRAR_TEST_DEFAULT'] = $value;
                $store = self::compiled($dsns, '%env(GRAPH_REGISTRAR_TEST_DEFAULT)%')->get(GraphStoreInterface::class);
                self::assertInstanceOf(AdapterGraphStore::class, $store);
                self::assertInstanceOf($class, $store->adapter);
                self::assertSame($connection, $store->connection);
            }
        } finally {
            unset($_SERVER['GRAPH_REGISTRAR_TEST_DEFAULT']);
        }
    }

    /**
     * An unknown default connection fails when the store is built, not at compile.
     */
    public function testDefaultConnectionUnknown(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], 'nope');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The default graph connection must be one of [sqlite], got "nope"');
        $container->get(GraphStoreInterface::class);
    }

    /**
     * The connection adapter and the store use the chosen connection namespace.
     */
    public function testNamespace(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], namespaces: ['sqlite' => 'staging']);
        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        $store->ensureSchema();

        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertSame(['staging'], $adapters->get('sqlite')->namespaces());
        self::assertSame('sqlite', $store->connection);
    }

    /**
     * The store uses the default namespace in place of the connection namespace.
     *
     * The connection adapter in the adapter locator keeps the connection
     * namespace.
     */
    public function testDefaultNamespace(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], namespaces: ['sqlite' => 'staging'], defaultNamespace: 'preview');
        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        $store->ensureSchema();
        $store->upsertNode(Id\NodeId::of('x'), Props\NodeProps::of());

        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertSame(['preview'], $adapters->get('sqlite')->namespaces());
        self::assertSame([1, 0], [$store->adapter->counts()->nodes(), $adapters->get('sqlite')->counts()->nodes()]);
        self::assertSame('sqlite', $store->connection);
    }

    /**
     * An empty default namespace keeps the connection namespace.
     */
    public function testDefaultNamespaceEmpty(): void
    {
        $store = self::compiled(['sqlite' => 'sqlite:///:memory:'], namespaces: ['sqlite' => 'staging'], defaultNamespace: '')->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        $store->ensureSchema();

        self::assertSame(['staging'], $store->adapter->namespaces());
    }

    /**
     * The default namespace applies without a connection namespace.
     */
    public function testDefaultNamespaceOnly(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], defaultNamespace: 'preview');
        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        $store->ensureSchema();
        $store->upsertNode(Id\NodeId::of('x'), Props\NodeProps::of());

        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertSame(['preview'], $adapters->get('sqlite')->namespaces());
        self::assertSame([1, 0], [$store->adapter->counts()->nodes(), $adapters->get('sqlite')->counts()->nodes()]);
    }

    /**
     * Each connection adapter uses the namespace chosen for that connection.
     *
     * A connection without a chosen namespace uses the default namespace.
     */
    public function testNamespacePerConnection(): void
    {
        $container = self::compiled(['a' => 'sqlite:///:memory:', 'b' => 'sqlite:///:memory:', 'c' => 'sqlite:///:memory:'], namespaces: ['b' => 'staging', 'c' => 'preview']);
        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);

        $namespaces = [];
        foreach (['a', 'b', 'c'] as $name) {
            $adapters->get($name)->ensureSchema();
            $namespaces[$name] = $adapters->get($name)->namespaces();
        }
        self::assertSame(['a' => [], 'b' => ['staging'], 'c' => ['preview']], $namespaces);

        // the base adapter uses the same database, in the default namespace
        $bases = $container->get(DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $bases);
        $bases->get('b')->ensureSchema();
        self::assertSame(['staging'], $bases->get('b')->namespaces());
        $base = $bases->get('b');
        self::assertSame(0, $base->counts()->nodes());
        $adapters->get('b')->upsertNode(Id\NodeId::of('x'), Props\NodeProps::of());
        self::assertSame([0, 1], [$base->counts()->nodes(), $adapters->get('b')->counts()->nodes()]);
    }

    /**
     * Without a connection namespace, the base adapter is the connection adapter.
     */
    public function testBaseAdapterNoNamespace(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:']);
        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        $bases = $container->get(DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $bases);

        self::assertSame($adapters->get('sqlite'), $bases->get('sqlite'));
    }

    /**
     * Only the requested connection adapter is built.
     */
    public function testAdapterLazy(): void
    {
        $adapters = self::compiled(['sqlite' => 'sqlite:///:memory:', 'broken' => 'nope://x'])->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $adapters->get('sqlite'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no graph adapter factory supports it');
        $adapters->get('broken');
    }

    /**
     * The adapters build plain nodes by default.
     */
    public function testDefaultNodeFactory(): void
    {
        $store = self::compiled(['sqlite' => 'sqlite:///:memory:'])->get(GraphStoreInterface::class);
        self::assertInstanceOf(GraphStoreInterface::class, $store);
        $store->ensureSchema();
        $store->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());
        $store->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of(['name' => 'B']));
        $store->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of());

        self::assertInstanceOf(Node\Node::class, $store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
            from: Id\NodeId::of('a'),
        ))->node(Id\NodeId::of('b')));
    }

    /**
     * The app node factory reaches every adapter and every namespace.
     */
    public function testNodeFactory(): void
    {
        // a chosen namespace, so the store adapter comes from withNamespace()
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], namespaces: ['sqlite' => 'chosen'], before: static function (ContainerBuilder $container): void {
            $container->setDefinition(Node\NodeFactoryInterface::class, (new Definition(Node\NodeFactoryInterface::class))->setSynthetic(true)->setPublic(true));
        });
        $container->set(Node\NodeFactoryInterface::class, new class implements Node\NodeFactoryInterface {
            public function create(Id\NodeId $id, Props\NodePropsInterface $props): Node\NodeWithProps
            {
                return new Node\NodeWithProps(new Node\Node(Id\NodeId::of('app:' . $id->value)), $props);
            }
        });
        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);

        foreach ([$store, $store->withNamespace('registrar_test')] as $graph) {
            $graph->ensureSchema();
            $graph->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());
            $graph->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of(['name' => 'B']));
            $graph->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of());

            $reached = $graph->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                from: Id\NodeId::of('a'),
            ));
            self::assertSame(Id\NodeId::list(['app:b']), $reached->ids());
            self::assertSame('B', $reached->props(Id\NodeId::of('app:b'))['name']);
            self::assertInstanceOf(Node\NodeInterface::class, $reached->node(Id\NodeId::of('app:b')));
        }
    }

    /**
     * The app props factory reaches every adapter and every namespace.
     */
    public function testPropsFactory(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], namespaces: ['sqlite' => 'chosen'], before: static function (ContainerBuilder $container): void {
            $container->setDefinition(Props\PropsFactoryInterface::class, (new Definition(Tests\Fixture\CityPropsFactory::class))->setPublic(true));
        });
        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);

        foreach ([$store, $store->withNamespace('registrar_test')] as $graph) {
            $graph->ensureSchema();
            $graph->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());
            $graph->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of(['name' => 'B']));
            $graph->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of(['distanceKm' => 3]));

            $b = $graph->loadNode(Id\NodeId::of('b'))?->props;
            self::assertInstanceOf(Tests\Fixture\CityProps::class, $b);
            self::assertSame('B', $b->name);
            foreach ($graph->edges() as $props) {
                self::assertInstanceOf(Tests\Fixture\RoadProps::class, $props);
                self::assertSame(3, $props->distanceKm);
            }
        }
    }

    /**
     * Without an app props factory, the props are as read.
     */
    public function testDefaultPropsFactory(): void
    {
        $store = self::compiled(['sqlite' => 'sqlite:///:memory:'])->get(GraphStoreInterface::class);
        self::assertInstanceOf(GraphStoreInterface::class, $store);
        $store->ensureSchema();
        $store->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of(['name' => 'A']));

        self::assertInstanceOf(Props\NodeProps::class, $store->loadNode(Id\NodeId::of('a'))?->props);
    }

    /**
     * An adapter that takes no node factory is left unchanged.
     */
    public function testNotFactoryAware(): void
    {
        $container = self::compiled(['recording' => 'recording://'], before: static function (ContainerBuilder $container): void {
            $container->setDefinition(Double\RecordingAdapterFactory::class, (new Definition(Double\RecordingAdapterFactory::class))->addTag(DependencyInjection\GraphServiceRegistrar::ADAPTER_FACTORY_TAG));
        });
        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);

        self::assertInstanceOf(Tests\Double\RecordingAdapter::class, $adapters->get('recording'));
    }

    /**
     * An app definition of a built-in adapter factory is kept.
     */
    public function testAppAdapterFactory(): void
    {
        $container = new ContainerBuilder();
        $definition = new Definition(Doctrine\SqlAdapterFactory::class);
        $container->setDefinition(Doctrine\SqlAdapterFactory::class, $definition);
        DependencyInjection\GraphServiceRegistrar::register($container, ['sqlite' => 'sqlite:///:memory:']);

        self::assertSame($definition, $container->getDefinition(Doctrine\SqlAdapterFactory::class));
    }

    /**
     * An app GraphAdapterFactoryInterface builds every connection adapter.
     */
    public function testAppAdapterFactoryInterface(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], before: static function (ContainerBuilder $container): void {
            $container->setDefinition(Adapter\Factory\GraphAdapterFactoryInterface::class, new Definition(Double\RecordingAdapterFactory::class));
        });
        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);

        self::assertInstanceOf(Tests\Double\RecordingAdapter::class, $adapters->get('sqlite'));
    }

    /**
     * An app GraphStoreInterface is kept.
     */
    public function testAppGraphStore(): void
    {
        $container = new ContainerBuilder();
        $definition = new Definition(AdapterGraphStore::class);
        $container->setDefinition(GraphStoreInterface::class, $definition);
        DependencyInjection\GraphServiceRegistrar::register($container, ['sqlite' => 'sqlite:///:memory:']);

        self::assertFalse($container->hasAlias(GraphStoreInterface::class));
        self::assertSame($definition, $container->getDefinition(GraphStoreInterface::class));
    }

    /**
     * The adapters, base adapters, locators and built-in sources are public.
     *
     * The Drupal container reaches a located service by service id at runtime.
     */
    public function testPublicServices(): void
    {
        $container = new ContainerBuilder();
        DependencyInjection\GraphServiceRegistrar::register($container, ['a' => 'sqlite:///:memory:', 'b' => 'sqlite:///:memory:'], namespaces: ['b' => 'staging']);

        $definitions = [
            'graph.connection.a',
            'graph.connection.b',
            'graph.connection.b.base',
            DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS,
            Source\DemoData::class,
            Source\Bench\GraphGenerator::class,
        ];
        foreach ($definitions as $id) {
            self::assertTrue($container->getDefinition($id)->isPublic(), $id);
        }
        foreach ([DependencyInjection\GraphAdapterLocator::class, DependencyInjection\GraphSourceLocator::class] as $id) {
            self::assertTrue($container->getAlias($id)->isPublic(), $id);
        }
    }

    /**
     * The locators autowire as ContainerInterface by constructor argument name.
     */
    public function testLocatorArguments(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:'], before: static function (ContainerBuilder $container): void {
            $container->setDefinition(Double\LocatorConsumer::class, (new Definition(Double\LocatorConsumer::class))->setAutowired(true)->setPublic(true));
        });
        $consumer = $container->get(Double\LocatorConsumer::class);
        self::assertInstanceOf(Double\LocatorConsumer::class, $consumer);

        self::assertSame($container->get(DependencyInjection\GraphAdapterLocator::class), $consumer->graphAdapters);
        self::assertSame($container->get(DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS), $consumer->graphBaseAdapters);
        self::assertSame($container->get(DependencyInjection\GraphSourceLocator::class), $consumer->graphSources);
    }

    /**
     * Every connection is in the adapter locator.
     */
    public function testAdapterLocator(): void
    {
        $container = self::compiled(['sqlite' => 'sqlite:///:memory:', 'file' => 'file://' . self::dir()]);
        // public, by the GraphAdapterLocator class name
        $adapters = $container->get(DependencyInjection\GraphAdapterLocator::class);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        self::assertSame($adapters, $container->get(DependencyInjection\GraphServiceRegistrar::ADAPTERS));
        self::assertSame(['sqlite', 'file'], array_keys($adapters->getProvidedServices()));
    }

    /**
     * Tagged services join the built-in sources.
     */
    public function testTaggedSources(): void
    {
        $sources = self::compiled(['sqlite' => 'sqlite:///:memory:'], null, static function (ContainerBuilder $container): void {
            $container->setDefinition('my.source', (new Definition(Double\TinySource::class))->addTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
        })->get(DependencyInjection\GraphServiceRegistrar::SOURCES);

        self::assertInstanceOf(DependencyInjection\GraphSourceLocator::class, $sources);
        self::assertSame(['tiny', 'demo', 'generated'], array_keys($sources->getProvidedServices()));
        self::assertInstanceOf(Double\TinySource::class, $sources->get('tiny'));
        self::assertInstanceOf(Source\DemoData::class, $sources->get('demo'));
    }

    /**
     * A tagged service without a class uses the service id as the class.
     */
    public function testTaggedSourceClassFromId(): void
    {
        $sources = self::compiled(['sqlite' => 'sqlite:///:memory:'], null, static function (ContainerBuilder $container): void {
            $container->setDefinition(Double\TinySource::class, (new Definition())->addTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
        })->get(DependencyInjection\GraphSourceLocator::class);

        self::assertInstanceOf(DependencyInjection\GraphSourceLocator::class, $sources);
        self::assertInstanceOf(Double\TinySource::class, $sources->get('tiny'));
    }

    /**
     * Of two tagged sources with the same AsGraphSource name, the last one wins.
     */
    public function testTaggedSourceDuplicateName(): void
    {
        $container = new ContainerBuilder();
        foreach (['tiny.one', 'tiny.two'] as $id) {
            $container->setDefinition($id, (new Definition(Double\TinySource::class))->addTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
        }
        DependencyInjection\GraphServiceRegistrar::register($container, ['sqlite' => 'sqlite:///:memory:']);

        $sources = $container->getDefinition(DependencyInjection\GraphServiceRegistrar::SOURCES)->getArgument(0);
        self::assertIsArray($sources);
        self::assertInstanceOf(ServiceClosureArgument::class, $sources['tiny']);
        self::assertEquals([new Reference('tiny.two')], $sources['tiny']->getValues());
    }

    /**
     * An app definition of a built-in source is kept.
     */
    public function testAppSource(): void
    {
        $container = new ContainerBuilder();
        $definition = (new Definition(Source\DemoData::class))->addTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG);
        $container->setDefinition(Source\DemoData::class, $definition);
        DependencyInjection\GraphServiceRegistrar::register($container, ['sqlite' => 'sqlite:///:memory:']);

        self::assertSame($definition, $container->getDefinition(Source\DemoData::class));
    }

    /**
     * A tagged service that is not a source is rejected.
     */
    public function testTaggedNotASource(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "not.a.source" service is tagged graph.source but is not a');
        self::compiled(['sqlite' => 'sqlite:///:memory:'], null, static function (ContainerBuilder $container): void {
            $container->setDefinition('not.a.source', (new Definition(\stdClass::class))->addTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
        });
    }

    /**
     * No connections is an error.
     */
    public function testNoConnections(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No graph connection is configured');
        DependencyInjection\GraphServiceRegistrar::register(new ContainerBuilder(), []);
    }

    /**
     * Autoconfigured sources and adapter factories are tagged.
     */
    public function testAutoconfigure(): void
    {
        $container = new ContainerBuilder();
        DependencyInjection\GraphServiceRegistrar::autoconfigure($container);
        $autoconfigured = $container->getAutoconfiguredInstanceof();

        self::assertSame([DependencyInjection\GraphServiceRegistrar::SOURCE_TAG => [[]]], $autoconfigured[Source\GraphSourceInterface::class]->getTags());
        self::assertSame([DependencyInjection\GraphServiceRegistrar::ADAPTER_FACTORY_TAG => [[]]], $autoconfigured[Adapter\Factory\GraphAdapterFactoryInterface::class]->getTags());
    }
}
