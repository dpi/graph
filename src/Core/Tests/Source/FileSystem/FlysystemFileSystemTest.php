<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\FileSystem;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToListContents;
use League\Flysystem\UnableToRetrieveMetadata;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

/**
 * A bucket, as an in-memory Flysystem file system, as the `s3` scheme.
 */
final class FlysystemFileSystemTest extends TestCase
{
    private const MODIFIED = 1_790_000_000;

    private Filesystem $bucket;

    protected function setUp(): void
    {
        $this->bucket = new Filesystem(new InMemoryFilesystemAdapter());
        foreach (['hero.jpg' => 'hero', '2026/10/report.pdf' => 'report!', 'cache/thumbnail/hero.jpg' => 'small'] as $path => $contents) {
            $this->bucket->write($path, $contents, ['timestamp' => self::MODIFIED]);
        }
    }

    public function testNodes(): void
    {
        $source = new Source\FileSystem\FileSystemSource(new Source\FileSystem\FileSystems($this->fileSystem()));

        $props = [];
        foreach (Node\Nodes::of($source->nodes()) as $node => $nodeProps) {
            self::assertInstanceOf(Source\FileSystem\FlysystemFileNode::class, $node);
            $props[(string) $node->uri()] = $nodeProps->toArray();
        }
        ksort($props);

        self::assertSame(2, $source->nodeCount());
        self::assertSame([
            's3://2026/10/report.pdf' => ['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM, 'scheme' => 's3', 'path' => '2026/10/report.pdf', 'uri' => 's3://2026/10/report.pdf', 'directory' => '2026/10', 'present' => true, 'size' => 7, 'modified' => self::MODIFIED],
            's3://hero.jpg' => ['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM, 'scheme' => 's3', 'path' => 'hero.jpg', 'uri' => 's3://hero.jpg', 'directory' => '', 'present' => true, 'size' => 4, 'modified' => self::MODIFIED],
        ], $props, 'Not what is left out (cache/), nor the directories');
    }

    public function testId(): void
    {
        $id = $this->fileSystem()->node(new Source\FileSystem\FileUri('s3', 'hero.jpg'))->id()->value;

        self::assertMatchesRegularExpression('/^file:flysystem:s3:[0-9a-f]{32}$/', $id);
        self::assertStringNotContainsString('hero', $id);
    }

    public function testLocalFileSameUri(): void
    {
        $uri = new Source\FileSystem\FileUri('s3', 'hero.jpg');

        self::assertNotSame(
            (new Source\FileSystem\LocalFileSystem('s3', vfsStream::url('root'), new Source\FileSystem\FileIds('salt')))->node($uri)->id(),
            $this->fileSystem()->node($uri)->id(),
        );
    }

    public function testFile(): void
    {
        $fileSystems = new Source\FileSystem\FileSystems($this->fileSystem());

        $file = $fileSystems->file('s3://2026/10/report.pdf') ?? self::fail('The file is there');
        self::assertSame($fileSystems->node('s3://2026/10/report.pdf')?->id(), $file->node->id());
        self::assertSame(7, $file->props['size']);
        self::assertSame(self::MODIFIED, $file->props['modified']);
        self::assertTrue($file->props[Source\FileSystem\FileNodeInterface::PRESENT]);

        self::assertNull($fileSystems->file('s3://missing.jpg'), 'Not in the bucket');
        self::assertNull($fileSystems->file('s3://2026'), 'A directory is no file');
        self::assertNull($fileSystems->file('s3://cache/thumbnail/hero.jpg'), 'Left out');
        self::assertSame(
            ['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM, 'scheme' => 's3', 'path' => 'missing.jpg', 'uri' => 's3://missing.jpg', 'directory' => ''],
            $fileSystems->node('s3://missing.jpg')?->props()->toArray(),
            'Made from its uri alone, it is not present: nothing found it',
        );
    }

    /**
     * An empty listing would mark every file as missing, so a failed bucket
     * listing is an error.
     */
    public function testUnlistableBucket(): void
    {
        $adapter = new class extends InMemoryFilesystemAdapter {
            public function listContents(string $path, bool $deep): iterable
            {
                throw UnableToListContents::atLocation($path, $deep, new \RuntimeException('Access denied'));
            }

            public function fileSize(string $path): FileAttributes
            {
                throw UnableToRetrieveMetadata::fileSize($path, 'Access denied');
            }

            public function fileExists(string $path): bool
            {
                throw new UnableToCheckFileExistence('Access denied');
            }
        };
        $fileSystem = new Source\FileSystem\FlysystemFileSystem('s3', new Filesystem($adapter), new Source\FileSystem\FileIds('salt'));

        try {
            iterator_to_array($fileSystem->files());
            self::fail('The listing fails');
        } catch (UnableToListContents) {
        }
        $this->expectException(FilesystemException::class);
        $fileSystem->file(new Source\FileSystem\FileUri('s3', 'hero.jpg'));
    }

    public function testNodeFromProps(): void
    {
        $node = $this->fileSystem()->node(new Source\FileSystem\FileUri('s3', '2026/10/report.pdf'));

        $stored = Source\FileSystem\FlysystemFileNode::fromStored($node->id(), $node->props());

        self::assertSame($node->id(), $stored->id());
        self::assertSame('s3://2026/10/report.pdf', (string) $stored->uri());
        self::assertTrue(Source\FileSystem\FlysystemFileNode::applies($node->id(), Props\NodeProps::of()));
        self::assertFalse(Source\FileSystem\FlysystemFileNode::applies(Id\NodeId::of('file:local:s3:0123'), Props\NodeProps::of()));
    }

    public function testStoredNodeUri(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\FileSystem\FlysystemFileNode::fromStored(Id\NodeId::of('file:flysystem:s3:0123'), Props\NodeProps::of());
    }

    public function testOtherScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fileSystem()->node(new Source\FileSystem\FileUri('uploads', 'hero.jpg'));
    }

    private function fileSystem(): Source\FileSystem\FlysystemFileSystem
    {
        return new Source\FileSystem\FlysystemFileSystem('s3', $this->bucket, new Source\FileSystem\FileIds('salt'), new Source\FileSystem\FileFilter(exclude: ['cache']));
    }
}
