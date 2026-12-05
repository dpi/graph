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
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Support;
use Dpi\Graph\Tests;

use function Safe\file_get_contents;
use function Safe\mkdir;
use function Safe\realpath;
use function Safe\rmdir;
use function Safe\unlink;

/**
 * The contract on a FileAdapter, plus the file handling.
 */
final class FileAdapterTest extends Tests\Contract\AbstractGraphAdapterContract
{
    private static string $dir;

    #[\Override]
    protected function createAdapter(): Adapter\GraphAdapterInterface
    {
        self::$dir = sys_get_temp_dir() . '/graph-files-' . bin2hex(random_bytes(4));

        return new Adapter\File\FileAdapter(self::$dir);
    }

    /**
     * The adapter directory already belongs to the test, and the tests check
     * the files there.
     */
    #[\Override]
    protected function isolate(Adapter\GraphAdapterInterface $adapter): Adapter\GraphAdapterInterface
    {
        return $adapter;
    }

    /**
     * Writes reach the files only after save().
     */
    #[\Override]
    protected function persist(Adapter\GraphAdapterInterface $adapter): void
    {
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $adapter);
        $adapter->save();
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (['nodes.json', 'edges.json', 'paths.json'] as $file) {
            if (is_file(self::$dir . "/{$file}")) {
                unlink(self::$dir . "/{$file}");
            }
        }
        if (is_dir(self::$dir)) {
            rmdir(self::$dir);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function read(string $file): array
    {
        return Support\Value::maps(json_decode(file_get_contents(self::$dir . "/{$file}"), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testSave(): void
    {
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $this->adapter);
        $this->adapter->save();

        $nodes = $this->read('nodes.json');
        self::assertCount(16, $nodes);
        self::assertSame(['id' => 'ZRH', 'name' => 'Zurich', 'country' => 'CH', 'population' => 420_000, 'closed' => true], $nodes[11]);

        $edges = $this->read('edges.json');
        self::assertCount(23, $edges);
        self::assertSame(['from' => 'LON', 'to' => 'PAR', 'distanceKm' => 460], array_slice($edges[0], 0, 3));

        self::assertSame([[
            'id' => 'grand-tour',
            'nodes' => ['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE'],
            'name' => 'Grand tour',
            'owner' => 'sam',
            'tags' => ['holiday', 'summer'],
        ]], $this->read('paths.json'));
    }

    public function testSavePaths(): void
    {
        // realpath() resolves `web/..` only when web exists
        mkdir(self::$dir . '/web', recursive: true);
        $adapter = new Adapter\File\FileAdapter(self::$dir . '/./web//../');
        $adapter->reset();
        $written = $adapter->save();
        rmdir(self::$dir . '/web');

        $dir = realpath(self::$dir);
        self::assertSame(["{$dir}/nodes.json", "{$dir}/edges.json", "{$dir}/paths.json"], $written);
    }

    public function testLazyRead(): void
    {
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $this->adapter);
        // no files yet: fine, because nothing is read
        $reader = new Adapter\File\FileAdapter(self::$dir);
        $this->adapter->save();

        $store = new AdapterGraphStore($reader);
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            filter: Source\DemoData::passable(),
        ))?->ids());
        self::assertSame(Id\NodeId::list(['LON', 'BRU', 'AMS', 'BER', 'PRG', 'VIE']), $store->loadPath(Id\PathId::of('grand-tour'))?->ids());
    }

    public function testReadCache(): void
    {
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $this->adapter);
        $this->adapter->save();
        $reader = new Adapter\File\FileAdapter(self::$dir);
        self::assertNotNull($reader->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            maxHops: 10,
            filter: null,
        )));

        $empty = new Adapter\File\FileAdapter(self::$dir);
        $empty->reset();
        $empty->save();

        self::assertNotNull($reader->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('LON'),
            to: Id\NodeId::of('VIE'),
            maxHops: 10,
            filter: null,
        )));
    }

    public function testWriteClearsCache(): void
    {
        self::assertNull($this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ROM'),
            to: Id\NodeId::of('LON'),
        )));
        $this->store->connect(Id\NodeId::of('ROM'), Id\NodeId::of('LON'), Props\EdgeProps::of());

        self::assertSame(Id\NodeId::list(['ROM', 'LON']), $this->store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: Id\NodeId::of('ROM'),
            to: Id\NodeId::of('LON'),
        ))?->ids());
    }
}
