<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle\DependencyInjection;

use Dpi\Graph\Adapter\Factory\GraphAdapterFactoryInterface;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Source\GraphSourceInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * Reads the `graph:` config from config/packages/graph.yaml.
 *
 * The config is shaped like framework.messenger.transports:
 *
 *     graph:
 *         # when empty, the first connection with a non-empty DSN
 *         default: ~
 *         connections:
 *             mysql: '%env(DATABASE_URL)%'
 *
 * GraphServicesPass turns the connections into services, skipping each
 * connection with an empty DSN. Autoconfigured services that implement
 * GraphSourceInterface or GraphAdapterFactoryInterface are tagged for
 * GraphServiceRegistrar.
 *
 * @internal
 */
final class GraphExtension extends Extension implements ConfigurationInterface
{
    public function getAlias(): string
    {
        return 'graph';
    }

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('graph');
        /** @var ArrayNodeDefinition $root */
        $root = $tree->getRootNode();
        $root
            ->children()
            ->scalarNode('default')->defaultNull()->info('The connection GraphStoreInterface uses; when null or empty, the first connection with a non-empty DSN')->end()
            ->arrayNode('connections')
            ->useAttributeAsKey('name')
            ->normalizeKeys(false)
            ->scalarPrototype()->info('A DSN; the DSN scheme selects the adapter (see GraphAdapterFactory and GraphAdapterFactoryInterface)')->end()
            ->end()
            ->end();

        return $tree;
    }

    /**
     * @param array<mixed> $config
     */
    public function getConfiguration(array $config, ContainerBuilder $container): ConfigurationInterface
    {
        return $this;
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration($this, $configs);
        $container->setParameter('graph.default', $config['default']);
        $container->setParameter('graph.connections', $config['connections']);

        DependencyInjection\GraphServiceRegistrar::autoconfigure($container);
    }
}
