<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle\Tests;

use Dpi\Graph\Bundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests GraphBundle adds the graph extension and compiler pass.
 */
#[CoversClass(Bundle\GraphBundle\GraphBundle::class)]
final class GraphBundleTest extends TestCase
{
    /**
     * Tests build() adds GraphServicesPass.
     */
    public function testBuild(): void
    {
        $container = new ContainerBuilder();
        (new Bundle\GraphBundle\GraphBundle())->build($container);

        $passes = array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn (object $pass): bool => $pass instanceof Bundle\GraphBundle\DependencyInjection\GraphServicesPass,
        );
        self::assertCount(1, $passes);
    }

    /**
     * Tests the container extension is GraphExtension under the `graph` alias.
     */
    public function testContainerExtension(): void
    {
        $extension = (new Bundle\GraphBundle\GraphBundle())->getContainerExtension();
        self::assertInstanceOf(Bundle\GraphBundle\DependencyInjection\GraphExtension::class, $extension);
        self::assertSame('graph', $extension->getAlias());
    }
}
