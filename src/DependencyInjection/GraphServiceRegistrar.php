<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\Adapter\Bridge\Falkor;
use Dpi\Graph\Adapter\Bridge\Ladybug;
use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\Adapter\Bridge\Redis;
use Dpi\Graph\Adapter\Bridge\YouTrackDb;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the graph services in a Symfony DI container.
 *
 * The connections are given as connection name => DSN. The registrar:
 * - registers an adapter for each connection, in a service locator;
 * - registers GraphStoreInterface over the default connection;
 * - registers the graph sources, keyed by AsGraphSource name, in a service
 *   locator.
 *
 * The Symfony bundle (GraphServicesPass) and the Drupal module (the module
 * service provider) both use this class. Call register() after every other
 * service definition is added, so register() finds every tagged service.
 *
 * The services in the locators are public: the Drupal container resolves a
 * service closure by service id at runtime, so a closure cannot reach a
 * private service in Drupal.
 */
final class GraphServiceRegistrar
{
    /**
     * The service tag of each GraphAdapterFactoryInterface for GraphAdapterFactory.
     *
     * The tag works like the Symfony `messenger.transport_factory` tag.
     */
    public const ADAPTER_FACTORY_TAG = 'graph.adapter_factory';

    /**
     * The service id of the adapter locator.
     *
     * The adapter locator is a GraphAdapterLocator with the adapter of every
     * connection, keyed by connection name. The locator is also public under
     * the GraphAdapterLocator class name.
     */
    public const ADAPTERS = 'graph.adapters';

    /**
     * The service id of the base adapter locator.
     *
     * The base adapter locator is a public GraphAdapterLocator, keyed by
     * connection name. A base adapter is the connection adapter as built from
     * the DSN, before the namespace from the register() $namespaces applies:
     * the adapter in the default namespace of the connection.
     */
    public const BASE_ADAPTERS = 'graph.base_adapters';

    /**
     * The service tag of each GraphSourceInterface in the source locator.
     */
    public const SOURCE_TAG = 'graph.source';

    /**
     * The service id of the source locator.
     *
     * The source locator is a GraphSourceLocator with the graph sources to load,
     * keyed by AsGraphSource name. The locator is also public under the
     * GraphSourceLocator class name.
     */
    public const SOURCES = 'graph.sources';

    /**
     * The adapter factories, with the package that contains each factory.
     *
     * Every adapter except the file adapter is a separate package. A factory is
     * registered only when ContainerBuilder::willBeAvailable() reports the
     * package as available: not when the package is missing, and not when the
     * package is installed for development only while every package in
     * ADAPTER_PARENT_PACKAGES is not.
     *
     * @var array<class-string<Adapter\Factory\GraphAdapterFactoryInterface>, string>
     */
    private const ADAPTER_FACTORIES = [
        Doctrine\SqlAdapterFactory::class => 'dpi/graph-sql-adapter',
        Falkor\FalkorAdapterFactory::class => 'dpi/graph-falkor-adapter',
        Neo4j\Neo4jAdapterFactory::class => 'dpi/graph-neo4j-adapter',
        Ladybug\LadybugAdapterFactory::class => 'dpi/graph-ladybug-adapter',
        Redis\RedisAdapterFactory::class => 'dpi/graph-redis-adapter',
        YouTrackDb\YouTrackDbAdapterFactory::class => 'dpi/graph-youtrackdb-adapter',
        Adapter\File\FileAdapterFactory::class => 'dpi/graph-core',
    ];

    /**
     * The packages that register the adapter factories.
     *
     * An adapter package installed for development only is still registered
     * when one of these packages is also installed for development only.
     */
    private const ADAPTER_PARENT_PACKAGES = [
        'dpi/graph-dependency-injection',
        'dpi/graph-bundle',
        'dpi/graph-drupal',
    ];

    /**
     * The built-in graph sources, registered unless already defined.
     *
     * @var list<class-string<Source\GraphSourceInterface>>
     */
    private const SOURCE_CLASSES = [
        Source\DemoData::class,
        Source\Bench\GraphGenerator::class,
    ];

    /**
     * Tags app services by the interface the service implements.
     *
     * For autoconfigured services, tags each GraphSourceInterface with
     * SOURCE_TAG and each GraphAdapterFactoryInterface with
     * ADAPTER_FACTORY_TAG. Call this method while the app service definitions
     * are loaded, for example in a bundle extension or in register() of a
     * Drupal service provider.
     */
    public static function autoconfigure(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(Source\GraphSourceInterface::class)->addTag(self::SOURCE_TAG);
        $container->registerForAutoconfiguration(Adapter\Factory\GraphAdapterFactoryInterface::class)->addTag(self::ADAPTER_FACTORY_TAG);
    }

    /**
     * @param array<string, string> $dsns
     *   connection name => DSN, in order; the first connection is the default
     *   when $default is empty
     * @param mixed $default
     *   the default connection name: a string, an env placeholder, or null
     * @param array<string, string> $namespaces
     *   connection name => the namespace the connection adapter is built in
     * @param string|null $defaultNamespace
     *   the namespace of the GraphAdapterInterface and GraphStoreInterface
     *   services, in place of the default connection namespace from
     *   $namespaces; null or '' keeps the namespace from $namespaces
     *
     * @throws \LogicException
     *   when $dsns is empty
     */
    public static function register(ContainerBuilder $container, array $dsns, mixed $default = null, array $namespaces = [], ?string $defaultNamespace = null): void
    {
        if ([] === $dsns) {
            throw new \LogicException('No graph connection is configured');
        }

        foreach (self::ADAPTER_FACTORIES as $class => $package) {
            if (ContainerBuilder::willBeAvailable($package, $class, self::ADAPTER_PARENT_PACKAGES) && !$container->hasDefinition($class)) {
                $container->setDefinition($class, (new Definition($class))->addTag(self::ADAPTER_FACTORY_TAG));
            }
        }
        $container->setDefinition(Adapter\Factory\GraphAdapterFactory::class, (new Definition(Adapter\Factory\GraphAdapterFactory::class))
            ->setArguments([new TaggedIteratorArgument(self::ADAPTER_FACTORY_TAG)]));
        if (!$container->has(Adapter\Factory\GraphAdapterFactoryInterface::class)) {
            $container->setAlias(Adapter\Factory\GraphAdapterFactoryInterface::class, Adapter\Factory\GraphAdapterFactory::class);
        }

        $container->setDefinition(Node\NodeFactory::class, new Definition(Node\NodeFactory::class));
        if (!$container->has(Node\NodeFactoryInterface::class)) {
            $container->setAlias(Node\NodeFactoryInterface::class, Node\NodeFactory::class);
        }
        $container->setDefinition(Props\PropsFactory::class, new Definition(Props\PropsFactory::class));
        if (!$container->has(Props\PropsFactoryInterface::class)) {
            $container->setAlias(Props\PropsFactoryInterface::class, Props\PropsFactory::class);
        }
        $container->setDefinition(AdapterConfigurator::class, (new Definition(AdapterConfigurator::class))
            ->setArguments([new Reference(Node\NodeFactoryInterface::class), new Reference(Props\PropsFactoryInterface::class)]));

        $locator = $bases = [];
        foreach ($dsns as $name => $dsn) {
            $id = 'graph.connection.' . $name;
            $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
                ->setFactory([new Reference(Adapter\Factory\GraphAdapterFactoryInterface::class), 'create'])
                ->setArguments([new Definition(Adapter\Factory\Dsn::class, [$dsn])])
                ->setConfigurator([new Reference(AdapterConfigurator::class), 'configure']);
            $base = $id;
            if (isset($namespaces[$name])) {
                // withNamespace() keeps the node and props factories of the base adapter
                $base = $id . '.base';
                $container->setDefinition($base, $adapter->setPublic(true));
                $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
                    ->setFactory([new Reference($base), 'withNamespace'])
                    ->setArguments([$namespaces[$name]]);
            }
            $container->setDefinition($id, $adapter->setPublic(true));
            $bases[$name] = new ServiceClosureArgument(new Reference($base));
            $locator[$name] = new ServiceClosureArgument(new Reference($id));
        }
        self::locator($container, self::ADAPTERS, $locator, 'graphAdapters', GraphAdapterLocator::class);
        $container->setAlias(GraphAdapterLocator::class, self::ADAPTERS)->setPublic(true);
        self::locator($container, self::BASE_ADAPTERS, $bases, 'graphBaseAdapters', GraphAdapterLocator::class);
        $container->getDefinition(self::BASE_ADAPTERS)->setPublic(true);

        $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
            ->setFactory([DefaultConnection::class, 'adapter'])
            ->setArguments([$default, array_key_first($dsns), new Reference(self::ADAPTERS)]);
        if (null !== $defaultNamespace && '' !== $defaultNamespace) {
            // withNamespace() keeps the node and props factories of the default connection adapter
            $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
                ->setFactory([$adapter, 'withNamespace'])
                ->setArguments([$defaultNamespace]);
        }
        $container->setDefinition(Adapter\GraphAdapterInterface::class, $adapter);

        // the store connection name matches the name DefaultConnection::adapter() uses
        $name = (new Definition('string'))
            ->setFactory([DefaultConnection::class, 'name'])
            ->setArguments([$default, array_key_first($dsns)]);
        $container->setDefinition(AdapterGraphStore::class, (new Definition(AdapterGraphStore::class))
            ->setArguments([new Reference(Adapter\GraphAdapterInterface::class), $name]));
        if (!$container->has(GraphStoreInterface::class)) {
            $container->setAlias(GraphStoreInterface::class, AdapterGraphStore::class);
        }

        foreach (self::SOURCE_CLASSES as $class) {
            if (!$container->hasDefinition($class)) {
                $container->setDefinition($class, (new Definition($class))->setPublic(true)->addTag(self::SOURCE_TAG));
            }
        }
        $sources = [];
        foreach (array_keys($container->findTaggedServiceIds(self::SOURCE_TAG)) as $id) {
            $class = $container->getDefinition($id)->getClass() ?? $id;
            if (!is_subclass_of($class, Source\GraphSourceInterface::class)) {
                throw new \LogicException(sprintf('The "%s" service is tagged %s but is not a %s', $id, self::SOURCE_TAG, Source\GraphSourceInterface::class));
            }
            $sources[Source\AsGraphSource::nameOf($class)] = new ServiceClosureArgument(new Reference($id));
        }
        self::locator($container, self::SOURCES, $sources, 'graphSources', GraphSourceLocator::class);
        $container->setAlias(GraphSourceLocator::class, self::SOURCES)->setPublic(true);
    }

    /**
     * Registers a service locator and an autowiring alias for the locator.
     *
     * @param string $id
     *   the locator service id, e.g. GraphServiceRegistrar::ADAPTERS
     * @param array<string, ServiceClosureArgument> $services
     *   the located services, keyed by name
     * @param string $argumentName
     *   the constructor argument name that autowires the locator as
     *   ContainerInterface, e.g. graphAdapters
     * @param class-string $class
     *   the locator class
     */
    private static function locator(ContainerBuilder $container, string $id, array $services, string $argumentName, string $class): void
    {
        $container->setDefinition($id, (new Definition($class))
            ->setArguments([$services])
            ->addTag('container.service_locator'));
        $container->registerAliasForArgument($id, ContainerInterface::class, $argumentName);
    }
}
