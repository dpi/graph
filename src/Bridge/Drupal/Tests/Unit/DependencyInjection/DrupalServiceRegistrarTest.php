<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\DependencyInjection;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Console;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Node;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(Bridge\DependencyInjection\DrupalServiceRegistrar::class)]
final class DrupalServiceRegistrarTest extends TestCase
{
    /**
     * Registers the services, autowired and public.
     */
    public function testRegister(): void
    {
        $container = new ContainerBuilder();
        Bridge\DependencyInjection\DrupalServiceRegistrar::register($container);

        foreach ([
            Bridge\Adapter\DrupalAdapterFactory::class,
            Bridge\Source\EntityGraphSource::class,
            Bridge\Source\DrupalFileSystemSource::class,
            Bridge\Source\MenuGraphSource::class,
            Bridge\Source\BlockGraphSource::class,
            Bridge\Field\ReferenceMap::class,
            Bridge\Entity\DisplayModes::class,
            Bridge\Entity\EntityIds::class,
            Bridge\Html\FormattedText::class,
            Bridge\Url\LinkUris::class,
            Bridge\Url\InboundPaths::class,
            Bridge\Url\Visitor::class,
            Bridge\Sync\EntityGraphSync::class,
            Bridge\Usage\UsageResolver::class,
            Bridge\Health\ConnectionChecker::class,
            Bridge\Node\DrupalNodeFactory::class,
            Bridge\Command\DrupalGraphLoadCommand::class,
            Console\Command\GraphBenchCommand::class,
            Console\Command\GraphResetCommand::class,
        ] as $class) {
            $definition = $container->getDefinition($class);
            self::assertTrue($definition->isAutowired(), $class);
            self::assertTrue($definition->isAutoconfigured(), $class);
            self::assertTrue($definition->isPublic(), $class);
        }
        self::assertTrue($container->getDefinition(Console\Command\GraphBenchCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getDefinition(Console\Command\GraphResetCommand::class)->hasTag('console.command'));
        self::assertFalse($container->getDefinition(Source\Remote\RemoteUrls::class)->isAutowired());
        self::assertSame(Source\Remote\Web::class, (string) $container->getDefinition(Source\Remote\RemoteUrls::class)->getArgument(0));
        self::assertSame(\ClearUrls\ClearUrls::class, (string) $container->getDefinition(Source\Remote\Web::class)->getArgument(0));
        self::assertSame([\ClearUrls\ClearUrls::class, 'createDefault'], $container->getDefinition(\ClearUrls\ClearUrls::class)->getFactory());
        self::assertSame([true], $container->getDefinition(\ClearUrls\ClearUrls::class)->getArguments(), 'Referral parameters are kept');
        self::assertSame('entity.memory_cache', (string) $container->getDefinition(Bridge\Source\EntityGraphSource::class)->getArgument('$entityMemoryCache'));
        self::assertSame(Bridge\DependencyInjection\DrupalServiceRegistrar::FORMATTED_TEXT_CACHE_BIN, (string) $container->getDefinition(Bridge\Html\FormattedText::class)->getArgument('$cache'));
        self::assertSame(Bridge\Node\DrupalNodeFactory::class, (string) $container->getAlias(Node\NodeFactoryInterface::class));
        self::assertCount(1, array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn (object $pass): bool => $pass instanceof Bridge\DependencyInjection\EntityGraphListenersPass,
        ));
    }

    /**
     * An autoconfigured source is tagged graph.source, so the source is in the
     * source locator.
     */
    public function testAutoconfigure(): void
    {
        $container = new ContainerBuilder();
        DependencyInjection\GraphServiceRegistrar::autoconfigure($container);
        Bridge\DependencyInjection\DrupalServiceRegistrar::register($container);
        (new ResolveInstanceofConditionalsPass())->process($container);

        self::assertTrue($container->getDefinition(Bridge\Source\EntityGraphSource::class)->hasTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
        self::assertTrue($container->getDefinition(Bridge\Source\MenuGraphSource::class)->hasTag(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG));
    }

    /**
     * A service that a services.yml defined first, including a node factory, is
     * kept as defined.
     */
    public function testAlreadyDefined(): void
    {
        $container = new ContainerBuilder();
        $menus = $container->setDefinition(Bridge\Source\MenuGraphSource::class, new Definition(Bridge\Source\MenuGraphSource::class));
        $container->setDefinition(Node\NodeFactoryInterface::class, new Definition(Node\NodeFactory::class));
        Bridge\DependencyInjection\DrupalServiceRegistrar::register($container);

        self::assertSame($menus, $container->getDefinition(Bridge\Source\MenuGraphSource::class));
        self::assertFalse($menus->isAutowired());
        self::assertSame(Node\NodeFactory::class, $container->findDefinition(Node\NodeFactoryInterface::class)->getClass());
    }
}
