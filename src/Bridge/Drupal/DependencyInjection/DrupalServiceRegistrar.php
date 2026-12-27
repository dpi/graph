<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\DependencyInjection;

use ClearUrls;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Console;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the graph services in a Drupal container.
 *
 * Each service is autowired, autoconfigured and public. Services that are
 * already defined are kept unchanged.
 *
 * Call register() from the register() method of a service provider, so the
 * definitions are added before the container compiles and autoconfiguration
 * tags them.
 *
 * @internal
 */
final class DrupalServiceRegistrar
{
    /**
     * The service id of the cache bin for the filtered text of formatted text.
     */
    public const FORMATTED_TEXT_CACHE_BIN = 'cache.graph_formatted_text';

    /**
     * @param list<NamespaceSettings> $namespaces
     *   the settings for each namespace of a connection, including the
     *   listeners enabled for the namespace (EntityGraphListenersPass)
     */
    public static function register(ContainerBuilder $container, array $namespaces = []): void
    {
        foreach ([
            // Builds the drupal:// adapters. Connections per settings.php.
            Bridge\Adapter\DrupalAdapterFactory::class,
            // Site sources.
            Bridge\Source\DrupalFileSystemSource::class,
            Bridge\Source\MenuGraphSource::class,
            Bridge\Source\BlockGraphSource::class,
            // Utility services used by EntityGraphSource.
            Bridge\Field\ReferenceMap::class,
            Bridge\Entity\DisplayModes::class,
            Bridge\Entity\EntityIds::class,
            // Finds the inline blocks of Layout Builder, for LayoutSectionListener.
            Bridge\Source\Embed\InlineBlocks::class,
            Bridge\Url\LinkUris::class,
            Bridge\Url\InboundPaths::class,
            Bridge\Url\Visitor::class,
            // Syncs a single origin from any source that implements
            // OriginSourceInterface.
            Bridge\Sync\EntityGraphSync::class,
            // Finds what uses an entity, and what the entity uses, for the Graph tab, etc.
            Bridge\Usage\UsageResolver::class,
            // Checks each connection for the status report.
            Bridge\Health\ConnectionChecker::class,
            // Types nodes and props back as Drupal-specific classes.
            Bridge\Node\DrupalNodeFactory::class,
            Bridge\Props\DrupalPropsFactory::class,
        ] as $class) {
            self::define($container, $class, self::autowired($class));
        }

        // Commands.
        foreach ([
            Bridge\Command\DrupalGraphLoadCommand::class,
            Console\Command\GraphBenchCommand::class,
            Console\Command\GraphResetCommand::class,
        ] as $class) {
            self::define($container, $class, self::autowired($class)->addTag('console.command'));
        }

        if (!$container->hasDefinition(Node\NodeFactoryInterface::class) && !$container->hasAlias(Node\NodeFactoryInterface::class)) {
            $container->setAlias(Node\NodeFactoryInterface::class, Bridge\Node\DrupalNodeFactory::class)->setPublic(true);
        }
        if (!$container->hasDefinition(Props\PropsFactoryInterface::class) && !$container->hasAlias(Props\PropsFactoryInterface::class)) {
            $container->setAlias(Props\PropsFactoryInterface::class, Bridge\Props\DrupalPropsFactory::class)->setPublic(true);
        }

        // For now, we don't autowire RemoteUrls because we want it to instantiate
        // its default providers: YouTube and Vimeo (see RemoteUrls::__construct).
        // @todo do something about this.
        self::define($container, Source\Remote\RemoteUrls::class, (new Definition(Source\Remote\RemoteUrls::class))
            ->setArguments([new Reference(Source\Remote\Web::class)])
            ->setPublic(true));
        // Removes the tracking parameters of a page URL, when the site has
        // dpi/clearurls-php. Referral parameters, such as `ref`, are kept,
        // because a site can use the name for something else.
        if (class_exists(ClearUrls\ClearUrls::class)) {
            self::define($container, ClearUrls\ClearUrls::class, (new Definition(ClearUrls\ClearUrls::class))
                ->setFactory([ClearUrls\ClearUrls::class, 'createDefault'])
                ->setArguments([true])
                ->setPublic(true));
        }
        self::define($container, Source\Remote\Web::class, (new Definition(Source\Remote\Web::class))
            ->setArguments([new Reference(ClearUrls\ClearUrls::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true));

        // Site file systems.
        self::define($container, Source\FileSystem\FileIds::class, self::autowired(Source\FileSystem\FileIds::class)->setFactory([Bridge\File\DrupalFileSystems::class, 'ids']));
        self::define($container, Source\FileSystem\FileSystems::class, self::autowired(Source\FileSystem\FileSystems::class)
            ->setFactory([Bridge\File\DrupalFileSystems::class, 'create'])
            ->setArguments([new Reference(EntityGraphListenersPass::DISPATCHER), new Reference(Source\FileSystem\FileIds::class)]));
        // Decides which files to skip for each file system scheme.
        self::define($container, Bridge\File\DrupalFileFilterFactory::class, self::autowired(Bridge\File\DrupalFileFilterFactory::class));
        self::define($container, Bridge\File\DrupalFileUrls::class, self::autowired(Bridge\File\DrupalFileUrls::class)
            ->setFactory([Bridge\File\DrupalFileUrls::class, 'create'])
            ->setArguments([new Reference('stream_wrapper_manager'), new Reference(Source\FileSystem\FileSystems::class), new Reference('router.request_context')]));

        // Converts the settings of a source to and from the array in config.
        self::define($container, Bridge\Source\SourceSettingsSerializer::class, (new Definition(Bridge\Source\SourceSettingsSerializer::class))
            ->setFactory([Bridge\Source\SourceSettingsSerializer::class, 'create'])
            ->setPublic(true));

        self::define($container, Bridge\Source\EntityGraphSource::class, self::autowired(Bridge\Source\EntityGraphSource::class)
            ->setArgument('$entityMemoryCache', new Reference('entity.memory_cache', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        // Caches the filtered text of formatted text fields, when the site has
        // the formatted text cache bin.
        self::define($container, Bridge\Html\FormattedText::class, self::autowired(Bridge\Html\FormattedText::class)
            ->setArgument('$cache', new Reference(self::FORMATTED_TEXT_CACHE_BIN, ContainerInterface::NULL_ON_INVALID_REFERENCE)));

        $container->addCompilerPass(new EntityGraphListenersPass($namespaces));
    }

    /**
     * @param class-string $class
     */
    private static function autowired(string $class): Definition
    {
        return (new Definition($class))->setAutowired(true)->setAutoconfigured(true)->setPublic(true);
    }

    private static function define(ContainerBuilder $container, string $id, Definition $definition): void
    {
        if (!$container->hasDefinition($id) && !$container->hasAlias($id)) {
            $container->setDefinition($id, $definition);
        }
    }
}
