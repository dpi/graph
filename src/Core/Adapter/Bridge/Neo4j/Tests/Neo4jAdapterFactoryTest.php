<?php

/*
 * This file is part of dpi/graph-neo4j-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\Neo4j\Tests;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Neo4j;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs without a server, because the client connects on first use.
 */
#[CoversClass(Neo4j\Neo4jAdapterFactory::class)]
final class Neo4jAdapterFactoryTest extends TestCase
{
    public function testCreate(): void
    {
        $factory = new Neo4j\Neo4jAdapterFactory();

        self::assertTrue($factory->supports(new Adapter\Factory\Dsn('bolt://host:7687')));
        self::assertTrue($factory->supports(new Adapter\Factory\Dsn('neo4j://host:7687')));
        self::assertFalse($factory->supports(new Adapter\Factory\Dsn('http://host:7474')));
        self::assertInstanceOf(Neo4j\Neo4jAdapter::class, $factory->create(new Adapter\Factory\Dsn('bolt://user:password@host:7687')));
    }
}
