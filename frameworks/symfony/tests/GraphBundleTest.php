<?php

/*
 * This file is part of dpi/graph-symfony-dev.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace App\Tests;

use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Tests GraphBundle in a real kernel.
 *
 * Covers the graph services from config/packages/graph.yaml, and graph:load.
 */
final class GraphBundleTest extends KernelTestCase
{
    /**
     * Removes the exception handler that booting the kernel installs.
     *
     * PHPUnit flags a test that leaves an exception handler behind.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    /**
     * Tests the bundle gives the configured store.
     */
    public function testStore(): void
    {
        self::bootKernel();

        $store = self::getContainer()->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $store->adapter);
    }

    /**
     * Tests graph:load, then a fewest-hops path through the loaded demo data.
     */
    public function testLoadPath(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $console = new ApplicationTester($application);

        self::assertSame(0, $console->run(['command' => 'graph:load', '--reset' => true]), $console->getDisplay());
        self::assertStringContainsString('demo into sqlite (SqlAdapter): 16 nodes, 23 edges and 1 path in ', $console->getDisplay());

        $store = self::getContainer()->get(GraphStoreInterface::class);
        self::assertInstanceOf(GraphStoreInterface::class, $store);
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'FRA', 'MUC', 'VIE']), $store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
        ))?->ids());
    }
}
