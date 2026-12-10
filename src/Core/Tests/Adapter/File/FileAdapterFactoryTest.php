<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Adapter\File;

use Dpi\Graph\Adapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Adapter\File\FileAdapterFactory::class)]
final class FileAdapterFactoryTest extends TestCase
{
    public function testCreate(): void
    {
        $factory = new Adapter\File\FileAdapterFactory();

        self::assertTrue($factory->supports(new Adapter\Factory\Dsn('file:///tmp/graph')));
        self::assertFalse($factory->supports(new Adapter\Factory\Dsn('sqlite:///tmp/graph.db')));
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $factory->create(new Adapter\Factory\Dsn('file:///tmp/graph?format=json')));
        self::assertSame('Files (JSON)', Adapter\Factory\AsGraphAdapter::of($factory)?->label);
    }

    public function testUnknownFormat(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("A file:// DSN takes ?format=json, got 'format=xml'");
        (new Adapter\File\FileAdapterFactory())->create(new Adapter\Factory\Dsn('file:///tmp/graph?format=xml'));
    }
}
