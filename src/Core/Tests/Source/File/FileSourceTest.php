<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\File;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Source;
use PHPUnit\Framework\TestCase;

use function Safe\rmdir;
use function Safe\unlink;

final class FileSourceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/graph-file-source-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (['nodes.json', 'edges.json', 'paths.json'] as $file) {
            if (is_file($this->dir . '/' . $file)) {
                unlink($this->dir . '/' . $file);
            }
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testRead(): void
    {
        Source\DemoData::load(new AdapterGraphStore(new Adapter\File\FileAdapter($this->dir, new Adapter\File\JsonFormat())));
        $source = new Source\File\FileSource($this->dir);
        $demo = new Source\DemoData();

        self::assertSame('json', Source\AsGraphSource::nameOf(Source\File\FileSource::class));
        self::assertSame($demo->nodeCount(), $source->nodeCount());
        self::assertSame($demo->edgeCount(), $source->edgeCount());
        self::assertSame($demo->nodes()->toArray(), Node\Nodes::of($source->nodes())->toArray());
        self::assertSame(Path\Paths::of($demo->paths())->toArray(), Path\Paths::of($source->paths())->toArray());
    }

    public function testReadOtherStore(): void
    {
        Source\DemoData::load(new AdapterGraphStore(new Adapter\File\FileAdapter($this->dir)));
        $source = new Source\File\FileSource($this->dir);
        $copy = new AdapterGraphStore(new Adapter\File\FileAdapter($this->dir . '/nowhere'));

        $loaded = Source\GraphSourceLoader::load($source, $copy);
        if (is_file($this->dir . '/nowhere/nodes.json')) {
            unlink($this->dir . '/nowhere/nodes.json');
        }
        if (is_file($this->dir . '/nowhere/edges.json')) {
            unlink($this->dir . '/nowhere/edges.json');
        }
        if (is_file($this->dir . '/nowhere/paths.json')) {
            unlink($this->dir . '/nowhere/paths.json');
        }
        if (is_dir($this->dir . '/nowhere')) {
            rmdir($this->dir . '/nowhere');
        }

        self::assertSame((new Source\DemoData())->nodeCount(), $loaded->nodes);
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $copy->loadPath(Id\PathId::of('grand-tour'))?->ids());
    }

    public function testMissingDirectory(): void
    {
        $source = new Source\File\FileSource($this->dir . '/missing');

        self::assertSame(0, $source->nodeCount());
    }
}
