<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle\Tests\DependencyInjection;

use Dpi\Graph\Adapter;
use Dpi\Graph\Bundle;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests GraphExtension turns the `graph:` config into container parameters.
 */
#[CoversClass(Bundle\GraphBundle\DependencyInjection\GraphExtension::class)]
final class GraphExtensionTest extends TestCase
{
    public function testAlias(): void
    {
        $extension = new Bundle\GraphBundle\DependencyInjection\GraphExtension();
        self::assertSame('graph', $extension->getAlias());
        self::assertSame($extension, $extension->getConfiguration([], new ContainerBuilder()));
    }

    /**
     * Tests the config becomes the graph.default and graph.connections parameters.
     */
    public function testLoad(): void
    {
        $container = new ContainerBuilder();
        (new Bundle\GraphBundle\DependencyInjection\GraphExtension())->load([
            [
                'default' => 'graph-files',
                'connections' => [
                    'my-sql' => 'mysql://nowhere',
                    'graph-files' => 'file:///tmp/graph',
                ],
            ],
        ], $container);

        self::assertSame('graph-files', $container->getParameter('graph.default'));
        // normalizeKeys(false) keeps the hyphens in connection names
        self::assertSame([
            'my-sql' => 'mysql://nowhere',
            'graph-files' => 'file:///tmp/graph',
        ], $container->getParameter('graph.connections'));
        self::assertArrayHasKey(Source\GraphSourceInterface::class, $container->getAutoconfiguredInstanceof());
        self::assertArrayHasKey(Adapter\Factory\GraphAdapterFactoryInterface::class, $container->getAutoconfiguredInstanceof());
    }

    /**
     * Tests an empty config gives no default and no connections.
     */
    public function testLoadEmpty(): void
    {
        $container = new ContainerBuilder();
        (new Bundle\GraphBundle\DependencyInjection\GraphExtension())->load([[]], $container);

        self::assertNull($container->getParameter('graph.default'));
        self::assertSame([], $container->getParameter('graph.connections'));
    }
}
