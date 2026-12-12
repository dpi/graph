<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\FileSystem;

use Aws\Api\DateTimeResult;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use GuzzleHttp\Psr7\Response;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An S3 bucket, answered by the AWS SDK mock handler, as the `uploads` scheme.
 */
#[CoversClass(Source\FileSystem\S3FileSystem::class)]
#[CoversClass(Source\FileSystem\S3FileNode::class)]
final class S3FileSystemTest extends TestCase
{
    private const MODIFIED = 1_790_000_000;

    private MockHandler $mock;

    /**
     * The commands the bucket received: the command name, then the arguments.
     *
     * @var list<array{string, array<string, mixed>}>
     */
    private array $commands = [];

    protected function setUp(): void
    {
        $this->mock = new MockHandler();
        $this->commands = [];
    }

    public function testFiles(): void
    {
        $this->list([
            self::object('hero.jpg', 4),
            self::object('2026/10/report.pdf', 7, self::MODIFIED + 60),
            self::object('2026/'),
            self::object('2026/10/'),
        ]);

        $files = $this->files($this->fileSystem());

        self::assertSame([
            'uploads://hero.jpg' => [4, self::MODIFIED],
            'uploads://2026/10/report.pdf' => [7, self::MODIFIED + 60],
        ], $files, 'Not the folder markers');
        self::assertSame([['ListObjectsV2', ['Bucket' => 'media']]], $this->commands, 'The whole bucket, without a prefix');
    }

    /**
     * The prefix is how the scheme maps into the bucket: the uri path is the key
     * without the prefix.
     */
    #[DataProvider('prefixes')]
    public function testFilesPrefix(string $prefix, string $normalised): void
    {
        $this->list([
            self::object($normalised . '/'),
            self::object($normalised . '/hero.jpg', 4),
            self::object($normalised . '/2026/10/report.pdf', 7),
            self::object($normalised . '/2026/'),
        ]);

        $files = $this->files($this->fileSystem(prefix: $prefix));

        self::assertSame(['uploads://hero.jpg', 'uploads://2026/10/report.pdf'], array_keys($files));
        self::assertSame([['ListObjectsV2', ['Bucket' => 'media', 'Prefix' => $normalised . '/']]], $this->commands);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function prefixes(): iterable
    {
        yield 'plain' => ['uploads', 'uploads'];
        yield 'nested' => ['site/uploads', 'site/uploads'];
        yield 'slashes' => ['/site/uploads/', 'site/uploads'];
    }

    /**
     * A bucket lists a thousand objects a page, so each page asks for the next.
     */
    public function testFilesPages(): void
    {
        $this->list([self::object('uploads/a.txt', 1), self::object('uploads/b.txt', 2)], 'page-2');
        $this->list([self::object('uploads/c.txt', 3)], 'page-3');
        $this->list([self::object('uploads/2026/'), self::object('uploads/2026/d.txt', 4)]);

        $files = $this->files($this->fileSystem(prefix: 'uploads'));

        self::assertSame(['uploads://a.txt', 'uploads://b.txt', 'uploads://c.txt', 'uploads://2026/d.txt'], array_keys($files));
        self::assertSame([
            ['ListObjectsV2', ['Bucket' => 'media', 'Prefix' => 'uploads/']],
            ['ListObjectsV2', ['Bucket' => 'media', 'Prefix' => 'uploads/', 'ContinuationToken' => 'page-2']],
            ['ListObjectsV2', ['Bucket' => 'media', 'Prefix' => 'uploads/', 'ContinuationToken' => 'page-3']],
        ], $this->commands);
    }

    public function testFilesEmpty(): void
    {
        $this->mock->append($this->respond(new Result(['IsTruncated' => false, 'KeyCount' => 0])));

        self::assertSame([], $this->files($this->fileSystem()));
    }

    /**
     * Keys outside the prefix, keys no uri finds, and objects without a key are
     * skipped.
     */
    public function testFilesOddKeys(): void
    {
        $this->list([
            self::object('uploads', 1),
            self::object('uploads-old/hero.jpg', 1),
            self::object('uploads/a//b.txt', 1),
            self::object('uploads/../escape.txt', 1),
            self::object('uploads/./dot.txt', 1),
            self::object('uploads/ok.txt', 1),
            ['Key' => 42, 'Size' => 1],
            ['Size' => 1],
        ]);

        self::assertSame(['uploads://ok.txt'], array_keys($this->files($this->fileSystem(prefix: 'uploads'))));
    }

    public function testFilesFilter(): void
    {
        $this->list([
            self::object('uploads/hero.jpg', 4),
            self::object('uploads/cache/thumbnail/hero.jpg', 1),
            self::object('uploads/2026/notes.txt', 1),
            self::object('uploads/2026/report.pdf', 7),
        ]);
        $fileSystem = $this->fileSystem(prefix: 'uploads', filter: new Source\FileSystem\FileFilter(exclude: ['cache', '*.txt']));

        self::assertSame(['uploads://hero.jpg', 'uploads://2026/report.pdf'], array_keys($this->files($fileSystem)), 'The filter matches the path without the prefix');
    }

    /**
     * An empty listing would mark every file as missing, so a failed bucket
     * listing is an error.
     */
    public function testFilesUnlistable(): void
    {
        $this->mock->append($this->respond(self::error('AccessDenied', 403)));

        $this->expectException(S3Exception::class);
        iterator_to_array($this->fileSystem()->files());
    }

    /**
     * A failure on a later page is an error too, not a short listing.
     */
    public function testFilesLaterPageFails(): void
    {
        $this->list([self::object('a.txt', 1)], 'page-2');
        $this->mock->append($this->respond(self::error('InternalError', 500)));

        $this->expectException(S3Exception::class);
        iterator_to_array($this->fileSystem()->files());
    }

    public function testFilesNoSize(): void
    {
        $this->list([['Key' => 'hero.jpg', 'LastModified' => DateTimeResult::fromEpoch(self::MODIFIED)]]);

        $this->expectException(\UnexpectedValueException::class);
        iterator_to_array($this->fileSystem()->files());
    }

    public function testFilesNoModified(): void
    {
        $this->list([['Key' => 'hero.jpg', 'Size' => 4]]);

        $this->expectException(\UnexpectedValueException::class);
        iterator_to_array($this->fileSystem()->files());
    }

    public function testNodes(): void
    {
        $this->list([self::object('uploads/hero.jpg', 4), self::object('uploads/2026/10/report.pdf', 7)]);
        $source = new Source\FileSystem\FileSystemSource(new Source\FileSystem\FileSystems($this->fileSystem(prefix: 'uploads')));

        $props = [];
        foreach (Node\Nodes::of($source->nodes()) as $node => $nodeProps) {
            self::assertInstanceOf(Source\FileSystem\S3FileNode::class, $node);
            $props[(string) $node->uri()] = $nodeProps->toArray();
        }

        self::assertSame([
            'uploads://hero.jpg' => ['fileSystem' => Source\FileSystem\S3FileNode::FILE_SYSTEM, 'scheme' => 'uploads', 'path' => 'hero.jpg', 'uri' => 'uploads://hero.jpg', 'directory' => '', 'present' => true, 'size' => 4, 'modified' => self::MODIFIED],
            'uploads://2026/10/report.pdf' => ['fileSystem' => Source\FileSystem\S3FileNode::FILE_SYSTEM, 'scheme' => 'uploads', 'path' => '2026/10/report.pdf', 'uri' => 'uploads://2026/10/report.pdf', 'directory' => '2026/10', 'present' => true, 'size' => 7, 'modified' => self::MODIFIED],
        ], $props);
    }

    public function testFile(): void
    {
        $this->mock->append($this->respond(new Result(['ContentLength' => 7, 'LastModified' => DateTimeResult::fromEpoch(self::MODIFIED)])));

        $file = $this->fileSystem(prefix: 'site/uploads')->file(new Source\FileSystem\FileUri('uploads', '2026/10/report.pdf')) ?? self::fail('The file is there');

        self::assertSame('uploads://2026/10/report.pdf', (string) $file->uri);
        self::assertSame(7, $file->size);
        self::assertSame(self::MODIFIED, $file->modified);
        self::assertSame([['HeadObject', ['Bucket' => 'media', 'Key' => 'site/uploads/2026/10/report.pdf']]], $this->commands);
    }

    public function testFileNoPrefix(): void
    {
        $this->mock->append($this->respond(new Result(['ContentLength' => 4, 'LastModified' => DateTimeResult::fromEpoch(self::MODIFIED)])));

        self::assertNotNull($this->fileSystem()->file(new Source\FileSystem\FileUri('uploads', 'hero.jpg')));
        self::assertSame([['HeadObject', ['Bucket' => 'media', 'Key' => 'hero.jpg']]], $this->commands);
    }

    public function testFileInFileSystems(): void
    {
        $this->mock->append($this->respond(new Result(['ContentLength' => 4, 'LastModified' => DateTimeResult::fromEpoch(self::MODIFIED)])));
        $fileSystems = new Source\FileSystem\FileSystems($this->fileSystem());

        $file = $fileSystems->file('uploads://hero.jpg') ?? self::fail('The file is there');

        self::assertSame($fileSystems->node('uploads://hero.jpg')?->id(), $file->node->id());
        self::assertSame(4, $file->props['size']);
        self::assertTrue($file->props[Source\FileSystem\FileNodeInterface::PRESENT]);
    }

    /**
     * A missing object is no file, however S3 says so.
     */
    #[DataProvider('missing')]
    public function testFileMissing(string $code, int $status): void
    {
        $this->mock->append($this->respond(self::error($code, $status)));

        self::assertNull($this->fileSystem()->file(new Source\FileSystem\FileUri('uploads', 'missing.jpg')));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function missing(): iterable
    {
        yield 'HEAD' => ['NotFound', 404];
        yield 'GET' => ['NoSuchKey', 404];
        yield 'code only' => ['NoSuchKey', 400];
    }

    /**
     * An unreachable bucket, or a refused request, is an error, not a missing
     * file.
     */
    #[DataProvider('errors')]
    public function testFileError(string $code, int $status): void
    {
        $this->mock->append($this->respond(self::error($code, $status)));

        $this->expectException(S3Exception::class);
        $this->fileSystem()->file(new Source\FileSystem\FileUri('uploads', 'hero.jpg'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function errors(): iterable
    {
        yield 'forbidden' => ['AccessDenied', 403];
        yield 'no bucket' => ['NoSuchBucket', 400];
        yield 'server' => ['InternalError', 500];
    }

    public function testFileNoSize(): void
    {
        $this->mock->append($this->respond(new Result(['LastModified' => DateTimeResult::fromEpoch(self::MODIFIED)])));

        $this->expectException(\UnexpectedValueException::class);
        $this->fileSystem()->file(new Source\FileSystem\FileUri('uploads', 'hero.jpg'));
    }

    public function testFileFilter(): void
    {
        $fileSystem = $this->fileSystem(prefix: 'uploads', filter: new Source\FileSystem\FileFilter(exclude: ['cache']));

        self::assertNull($fileSystem->file(new Source\FileSystem\FileUri('uploads', 'cache/thumbnail/hero.jpg')));
        self::assertSame([], $this->commands, 'An excluded path is not looked up');
    }

    public function testFileOtherScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fileSystem()->file(new Source\FileSystem\FileUri('storage', 'hero.jpg'));
    }

    public function testNodeOtherScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->fileSystem()->node(new Source\FileSystem\FileUri('storage', 'hero.jpg'));
    }

    public function testScheme(): void
    {
        self::assertSame('uploads', $this->fileSystem()->scheme());

        $this->expectException(\InvalidArgumentException::class);
        new Source\FileSystem\S3FileSystem('not a scheme', $this->client(), 'media', new Source\FileSystem\FileIds('salt'));
    }

    public function testId(): void
    {
        $node = $this->fileSystem(prefix: 'secret-prefix')->node(new Source\FileSystem\FileUri('uploads', 'private/hero.jpg'));
        $id = $node->id()->value;

        self::assertMatchesRegularExpression('/^file:s3:uploads:[0-9a-f]{32}$/', $id);
        self::assertStringNotContainsString('hero', $id);
        self::assertStringNotContainsString('private', $id);
        self::assertStringNotContainsString('secret', $id);
        self::assertStringNotContainsString('media', $id);
        self::assertSame($id, (string) $node);
        self::assertSame('uploads://private/hero.jpg', (string) $node->uri());
    }

    /**
     * The node is the uri's: the same for any bucket or prefix the scheme maps
     * to, and different for another file system with the same uri.
     */
    public function testIdSameUri(): void
    {
        $uri = new Source\FileSystem\FileUri('uploads', 'hero.jpg');
        $node = $this->fileSystem()->node($uri);

        self::assertSame($node->id(), $this->fileSystem(prefix: 'site/uploads')->node($uri)->id());
        self::assertNotSame($node->id(), Source\FileSystem\S3FileNode::create($uri, new Source\FileSystem\FileIds('other salt'))->id());
        self::assertNotSame($node->id(), (new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root'), new Source\FileSystem\FileIds('salt')))->node($uri)->id());
        self::assertNotSame($node->id(), Source\FileSystem\FlysystemFileNode::create($uri, new Source\FileSystem\FileIds('salt'))->id());
    }

    public function testProps(): void
    {
        $uri = new Source\FileSystem\FileUri('uploads', '2026/10/report.pdf');
        $node = $this->fileSystem()->node($uri);

        self::assertSame(
            ['fileSystem' => 's3-file', 'scheme' => 'uploads', 'path' => '2026/10/report.pdf', 'uri' => 'uploads://2026/10/report.pdf', 'directory' => '2026/10'],
            $node->props()->toArray(),
            'Made from its uri alone, the node is not present: nothing found the file',
        );
        self::assertSame(
            ['fileSystem' => 's3-file', 'scheme' => 'uploads', 'path' => '2026/10/report.pdf', 'uri' => 'uploads://2026/10/report.pdf', 'directory' => '2026/10', 'present' => true, 'size' => 7, 'modified' => self::MODIFIED],
            $node->props(new Source\FileSystem\FileInfo($uri, 7, self::MODIFIED))->toArray(),
        );
    }

    public function testFromStored(): void
    {
        $node = $this->fileSystem()->node(new Source\FileSystem\FileUri('uploads', '2026/10/report.pdf'));

        $stored = Source\FileSystem\S3FileNode::fromStored($node->id(), $node->props());

        self::assertSame($node->id(), $stored->id());
        self::assertSame('uploads://2026/10/report.pdf', (string) $stored->uri());
    }

    public function testApplies(): void
    {
        $node = $this->fileSystem()->node(new Source\FileSystem\FileUri('uploads', 'hero.jpg'));

        self::assertTrue(Source\FileSystem\S3FileNode::applies($node->id(), Props\NodeProps::of()));
        self::assertFalse(Source\FileSystem\S3FileNode::applies(Id\NodeId::of('file:local:uploads:0123'), Props\NodeProps::of()));
        self::assertFalse(Source\FileSystem\S3FileNode::applies(Id\NodeId::of('file:flysystem:uploads:0123'), Props\NodeProps::of()));
    }

    public function testFromStoredOtherNode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An S3 file node is file:s3:scheme:hash, got "file:flysystem:uploads:0123"');
        Source\FileSystem\S3FileNode::fromStored(Id\NodeId::of('file:flysystem:uploads:0123'), Props\NodeProps::of(['scheme' => 'uploads', 'path' => 'hero.jpg']));
    }

    public function testFromStoredNoUri(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The S3 file node "file:s3:uploads:0123" has no scheme and path');
        Source\FileSystem\S3FileNode::fromStored(Id\NodeId::of('file:s3:uploads:0123'), Props\NodeProps::of());
    }

    private function fileSystem(string $prefix = '', Source\FileSystem\FileFilterInterface $filter = new Source\FileSystem\FileFilter()): Source\FileSystem\S3FileSystem
    {
        return new Source\FileSystem\S3FileSystem(
            scheme: 'uploads',
            client: $this->client(),
            bucket: 'media',
            ids: new Source\FileSystem\FileIds('salt'),
            prefix: $prefix,
            filter: $filter,
        );
    }

    private function client(): S3Client
    {
        return new S3Client([
            'region' => 'us-east-1',
            'credentials' => false,
            'retries' => 0,
            'handler' => $this->mock,
        ]);
    }

    /**
     * Lists the files of the bucket.
     *
     * @return array<string, array{int, int}>
     *   uri => [size, modified]
     */
    private function files(Source\FileSystem\S3FileSystem $fileSystem): array
    {
        $files = [];
        foreach ($fileSystem->files() as $file) {
            $files[(string) $file->uri] = [$file->size, $file->modified];
        }

        return $files;
    }

    /**
     * Queues one ListObjectsV2 page.
     *
     * @param list<array<string, mixed>> $objects
     * @param string|null $next
     *   the continuation token of the next page, or null for the last page
     */
    private function list(array $objects, ?string $next = null): void
    {
        $page = ['Contents' => $objects, 'KeyCount' => count($objects), 'IsTruncated' => null !== $next];
        if (null !== $next) {
            $page['NextContinuationToken'] = $next;
        }
        $this->mock->append($this->respond(new Result($page)));
    }

    /**
     * Records the command the bucket receives, and answers with $answer.
     *
     * @param Result<string, mixed>|\Closure(CommandInterface): S3Exception $answer
     */
    private function respond(Result|\Closure $answer): \Closure
    {
        return function (CommandInterface $command) use ($answer): Result|S3Exception {
            $args = array_intersect_key($command->toArray(), array_flip(['Bucket', 'Prefix', 'Key', 'ContinuationToken']));
            $this->commands[] = [$command->getName(), $args];

            return $answer instanceof \Closure ? $answer($command) : $answer;
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(string $key, int $size = 0, int $modified = self::MODIFIED): array
    {
        return ['Key' => $key, 'Size' => $size, 'LastModified' => DateTimeResult::fromEpoch($modified), 'StorageClass' => 'STANDARD'];
    }

    private static function error(string $code, int $status): \Closure
    {
        return static fn (CommandInterface $command): S3Exception => new S3Exception(sprintf('%s (%d)', $code, $status), $command, [
            'code' => $code,
            'response' => new Response($status),
        ]);
    }
}
