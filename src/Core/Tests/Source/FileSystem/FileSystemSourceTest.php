<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\FileSystem;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An uploads and a storage directory, in vfsStream, as two schemes.
 */
final class FileSystemSourceTest extends TestCase
{
    private const MODIFIED = 1_790_000_000;

    private vfsStreamDirectory $root;

    protected function setUp(): void
    {
        $this->root = vfsStream::setup('root', null, [
            'uploads' => [
                'hero.jpg' => 'hero',
                '2026' => ['10' => ['report.pdf' => 'report!']],
            ],
            'storage' => [
                'hero.jpg' => 'secret hero',
            ],
        ]);
        foreach (['uploads/hero.jpg', 'uploads/2026/10/report.pdf', 'storage/hero.jpg'] as $path) {
            $this->root->getChild($path)->lastModified(self::MODIFIED);
        }
    }

    public function testNodes(): void
    {
        $source = new Source\FileSystem\FileSystemSource($this->fileSystems());

        $nodes = Node\Nodes::of($source->nodes());
        $props = [];
        foreach ($nodes as $node => $nodeProps) {
            self::assertInstanceOf(Source\FileSystem\LocalFileNode::class, $node);
            $props[(string) $node->uri()] = $nodeProps->toArray();
        }
        ksort($props);

        self::assertSame('filesystem', Source\AsGraphSource::nameOf(Source\FileSystem\FileSystemSource::class));
        self::assertSame(3, $source->nodeCount());
        self::assertSame(0, $source->edgeCount());
        self::assertSame([
            'storage://hero.jpg' => ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'storage', 'path' => 'hero.jpg', 'uri' => 'storage://hero.jpg', 'directory' => '', 'present' => true, 'size' => 11, 'modified' => self::MODIFIED],
            'uploads://2026/10/report.pdf' => ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'uploads', 'path' => '2026/10/report.pdf', 'uri' => 'uploads://2026/10/report.pdf', 'directory' => '2026/10', 'present' => true, 'size' => 7, 'modified' => self::MODIFIED],
            'uploads://hero.jpg' => ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'uploads', 'path' => 'hero.jpg', 'uri' => 'uploads://hero.jpg', 'directory' => '', 'present' => true, 'size' => 4, 'modified' => self::MODIFIED],
        ], $props);
    }

    public function testId(): void
    {
        $id = (string) $this->fileSystems()->node('storage://hero.jpg')?->id();

        self::assertMatchesRegularExpression('/^file:local:storage:[0-9a-f]{32}$/', $id);
        self::assertStringNotContainsString('hero', $id);
    }

    public function testIdSalt(): void
    {
        $id = $this->fileSystems()->node('uploads://hero.jpg')?->id();

        self::assertSame($id, $this->fileSystems()->node('uploads://hero.jpg')?->id());
        self::assertNotSame($id, $this->fileSystems('another salt')->node('uploads://hero.jpg')?->id());
        self::assertNotSame(
            $this->fileSystems()->node('uploads://hero.jpg')?->id(),
            $this->fileSystems()->node('storage://hero.jpg')?->id(),
            'The same path in another scheme is another file',
        );
    }

    /**
     * The file node found from the file uri is the same node that the scan
     * found.
     */
    public function testUri(): void
    {
        $fileSystems = $this->fileSystems();
        $scanned = Node\Nodes::of((new Source\FileSystem\FileSystemSource($fileSystems))->nodes())->ids();

        foreach (['uploads://hero.jpg', 'uploads://2026/10/report.pdf', 'storage://hero.jpg'] as $uri) {
            self::assertContains($fileSystems->node($uri)?->id(), $scanned, $uri);
        }
        self::assertSame(
            $fileSystems->node('uploads://2026/10/report.pdf')?->id(),
            $fileSystems->node('uploads:///2026//10/./report.pdf')?->id(),
            'However the uri is written',
        );
    }

    public function testFile(): void
    {
        $fileSystems = $this->fileSystems();

        $file = $fileSystems->file('uploads://2026/10/report.pdf') ?? self::fail('The file is there');
        self::assertSame($fileSystems->node('uploads://2026/10/report.pdf')?->id(), $file->node->id());
        self::assertSame(7, $file->props['size']);
        self::assertTrue($file->props[Source\FileSystem\FileNodeInterface::PRESENT]);

        self::assertNull($fileSystems->file('uploads://missing.jpg'), 'Not on disk');
        $missing = $fileSystems->node('uploads://missing.jpg') ?? self::fail('But it would have a node');
        self::assertSame(
            ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'uploads', 'path' => 'missing.jpg', 'uri' => 'uploads://missing.jpg', 'directory' => ''],
            $missing->props()->toArray(),
            'Made from its uri alone, it is not present: nothing found it',
        );
    }

    public function testOtherScheme(): void
    {
        $fileSystems = $this->fileSystems();

        self::assertNull($fileSystems->node('s3://hero.jpg'));
        self::assertNull($fileSystems->file('s3://hero.jpg'));
        self::assertNull($fileSystems->node('not a uri'));
    }

    public function testMissingDirectory(): void
    {
        $source = new Source\FileSystem\FileSystemSource(new Source\FileSystem\FileSystems(new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root/nowhere'), new Source\FileSystem\FileIds('salt'))));

        self::assertSame([], Node\Nodes::of($source->nodes())->ids());
    }

    /**
     * An excluded path (a file, or a directory with everything inside) is not
     * listed or found.
     */
    public function testExclude(): void
    {
        $uploads = $this->root->getChild('uploads');
        self::assertInstanceOf(vfsStreamDirectory::class, $uploads);
        vfsStream::create(['.htaccess' => 'deny', 'cache' => ['thumbnail' => ['hero.jpg' => 'small']], 'cached.css' => 'kept'], $uploads);
        $fileSystems = new Source\FileSystem\FileSystems(new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root/uploads'), new Source\FileSystem\FileIds('salt'), new Source\FileSystem\FileFilter(exclude: ['.htaccess', '/cache/'])));

        $uris = [];
        foreach ((new Source\FileSystem\FileSystemSource($fileSystems))->nodes() as $props) {
            $uris[] = $props['uri'];
        }
        sort($uris);

        self::assertSame(['uploads://2026/10/report.pdf', 'uploads://cached.css', 'uploads://hero.jpg'], $uris);
        self::assertNull($fileSystems->file('uploads://cache/thumbnail/hero.jpg'));
        self::assertNull($fileSystems->file('uploads://.htaccess'));
        self::assertNotNull($fileSystems->file('uploads://cached.css'), 'Only the directory itself, not a name it starts');
    }

    public function testDuplicateScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Source\FileSystem\FileSystems(
            new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root/uploads'), new Source\FileSystem\FileIds('salt')),
            new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root/storage'), new Source\FileSystem\FileIds('salt')),
        );
    }

    /**
     * A file node read back from the store has the file's uri again.
     */
    public function testStoredNode(): void
    {
        $graph = new AdapterGraphStore(new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])));
        $graph->ensureSchema();
        Source\GraphSourceLoader::load(new Source\FileSystem\FileSystemSource($this->fileSystems()), $graph);

        $stored = [];
        foreach ($graph->nodes() as $node => $props) {
            $stored[] = Source\FileSystem\LocalFileNode::fromStored($node->id(), $props);
        }
        $uris = array_map(static fn (Source\FileSystem\LocalFileNode $node): string => (string) $node->uri(), $stored);
        sort($uris);

        self::assertSame(['storage://hero.jpg', 'uploads://2026/10/report.pdf', 'uploads://hero.jpg'], $uris);
        foreach ($stored as $node) {
            self::assertSame($this->fileSystems()->node($node->uri())?->id(), $node->id());
        }
    }

    public function testStoredNodeUri(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\FileSystem\LocalFileNode::fromStored(Id\NodeId::of('file:local:uploads:0123'), Props\NodeProps::of());
    }

    public function testPairs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Source\FileSystem\FileSystemSource($this->fileSystems()))->pairs(1, 1);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function notUris(): iterable
    {
        yield 'no scheme' => ['hero.jpg'];
        yield 'bad scheme' => ['pub lic://hero.jpg'];
        yield 'no path' => ['uploads://'];
        yield 'only slashes' => ['uploads:///./'];
        yield 'climbs out' => ['uploads://2026/../../storage/hero.jpg'];
    }

    #[DataProvider('notUris')]
    public function testUriParts(string $uri): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\FileSystem\FileUri::parse($uri);
    }

    private function fileSystems(string $salt = 'salt'): Source\FileSystem\FileSystems
    {
        $ids = new Source\FileSystem\FileIds($salt);

        return new Source\FileSystem\FileSystems(
            new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root/uploads'), $ids),
            new Source\FileSystem\LocalFileSystem('storage', vfsStream::url('root/storage') . '/', $ids),
        );
    }
}
