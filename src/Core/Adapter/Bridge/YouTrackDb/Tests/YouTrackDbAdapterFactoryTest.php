<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb\Tests;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\YouTrackDb;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs without a server, because the client connects on first use.
 */
#[CoversClass(YouTrackDb\YouTrackDbAdapterFactory::class)]
final class YouTrackDbAdapterFactoryTest extends TestCase
{
    public function testCreate(): void
    {
        $factory = new YouTrackDb\YouTrackDbAdapterFactory();

        self::assertTrue($factory->supports(new Adapter\Factory\Dsn('youtrackdb://root:password@host:8182/graph')));
        self::assertFalse($factory->supports(new Adapter\Factory\Dsn('bolt://host:7687')));
        self::assertInstanceOf(YouTrackDb\YouTrackDbAdapter::class, $factory->create(new Adapter\Factory\Dsn('youtrackdb://root@host')));
    }

    public function testNoUser(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new YouTrackDb\YouTrackDbAdapterFactory())->create(new Adapter\Factory\Dsn('youtrackdb://host:8182/graph'));
    }
}
