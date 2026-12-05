<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Adapter\Factory;

use Dpi\Graph\Adapter;
use PHPUnit\Framework\TestCase;

final class DsnTest extends TestCase
{
    public function testFull(): void
    {
        $dsn = new Adapter\Factory\Dsn('BOLT://neo4j:s%40cret@neo4j:7687/db?a=1&b[]=2');

        self::assertSame('bolt', $dsn->getScheme());
        self::assertSame('neo4j', $dsn->getUser());
        self::assertSame('s@cret', $dsn->getPassword());
        self::assertSame('neo4j', $dsn->getHost());
        self::assertSame(7687, $dsn->getPort());
        self::assertSame('/db', $dsn->getPath());
        self::assertSame(['a' => '1', 'b' => ['2']], $dsn->getOptions());
        self::assertSame('BOLT://neo4j:s%40cret@neo4j:7687/db?a=1&b[]=2', $dsn->getOriginalDsn());
    }

    public function testPasswordNoUser(): void
    {
        $dsn = new Adapter\Factory\Dsn('falkordb://:pw@host/graph');

        self::assertSame('', $dsn->getUser());
        self::assertSame('pw', $dsn->getPassword());
        self::assertNull($dsn->getPort());
        self::assertSame(6379, $dsn->getPort(6379));
    }

    public function testEmptyAuthority(): void
    {
        $dsn = new Adapter\Factory\Dsn('sqlite:///var/data.db');

        self::assertSame('', $dsn->getHost());
        self::assertSame('/var/data.db', $dsn->getPath());
        self::assertSame('json', $dsn->getOption('format', 'json'));
    }

    public function testInvalidHost(): void
    {
        $dsn = new Adapter\Factory\Dsn('ladybug://:memory:');

        self::assertSame(':memory:', $dsn->getHost());
        self::assertNull($dsn->getPort());
        self::assertNull($dsn->getPath());
    }

    public function testInvalid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Adapter\Factory\Dsn('/just/a/path');
    }
}
