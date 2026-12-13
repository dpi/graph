<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Drupal\file\Entity\File;
use Drupal\graph\Controller\GraphFileSystemsController;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphFacets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\graph\Traits\S3fsTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Uri\WhatWg\Url;
use function Safe\file_put_contents;

/**
 * Tests the files of the S3 File System module (s3fs), in a bucket on an S3 server.
 *
 * The server is S3_TEST_URL (http://key:secret@host:port/bucket, set in phpunit.xml.dist), RustFS in DDEV and in CI.
 * Without S3, the test is skipped. Each test has a separate s3fs root folder in the bucket, emptied after the test.
 */
#[CoversClass(Bridge\Source\EventListener\S3fsFilesListener::class)]
#[CoversClass(Bridge\File\S3fsSchemes::class)]
#[CoversClass(Bridge\File\DrupalFileFilterFactory::class)]
#[CoversClass(Bridge\File\DrupalFileUrls::class)]
#[CoversClass(Source\FileSystem\S3FileSystem::class)]
#[CoversClass(GraphFileSystemsController::class)]
#[CoversClass(Pinto\GraphFileSystems::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class S3fsFilesTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  use S3fsTrait;

  protected static $modules = [
    'system',
    'user',
    'file',
    'image',
    'key',
    'flysystem',
    's3fs',
    'pinto',
    'graph',
  ];

  /**
   * Keys the test writes in the bucket outside the root folder, deleted after the test.
   *
   * @var list<string>
   */
  private array $outside = [];

  protected function setUp(): void {
    self::skipWithoutS3();
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installConfig(['system', 'file']);
    $this->setUpS3fs();
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();
  }

  protected function tearDown(): void {
    $this->tearDownS3fs();
    foreach ($this->outside as $key) {
      $this->s3Client()->deleteObject(['Bucket' => $this->s3Bucket, 'Key' => $key]);
    }
    parent::tearDown();
  }

  /**
   * Tests that the s3:// scheme is a separate file system, a type of file node apart from the files on disk.
   */
  public function testScheme(): void {
    self::assertInstanceOf(Source\FileSystem\S3FileSystem::class, $this->fileSystems()->get('s3'));
    self::assertInstanceOf(Source\FileSystem\LocalFileSystem::class, $this->fileSystems()->get('public'));

    self::assertSame(['s3://'], $this->schemeLabels(Source\FileSystem\S3FileNode::FILE_SYSTEM));
    self::assertSame([], $this->schemeLabels(Source\FileSystem\FlysystemFileNode::FILE_SYSTEM), 'Flysystem does not claim the s3fs scheme');
    self::assertNotContains('s3://', $this->schemeLabels(Source\FileSystem\LocalFileNode::FILE_SYSTEM));
    $facet = $this->container->get(GraphFacets::class)->find(Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\S3FileNode::FILE_SYSTEM]))->last();
    self::assertNotNull($facet);
    self::assertSame('S3 file', $facet->label());
    self::assertSame('S3 files', $facet->pluralLabel());
  }

  /**
   * Tests that a file entity of the scheme has an edge to the file in the bucket.
   *
   * A file without an entity is orphaned. Image style derivatives are skipped. The files are in the root folder.
   */
  public function testFileEntities(): void {
    file_put_contents('s3://2026/10/hero.jpg', 'hero');
    file_put_contents('s3://stray.pdf', 'stray');
    file_put_contents('s3://styles/thumbnail/s3/2026/10/hero.jpg', 'small');
    $file = File::create(['uri' => 's3://2026/10/hero.jpg']);
    $file->save();
    $hero = (string) $this->fileSystems()->node('s3://2026/10/hero.jpg')?->id();
    self::assertSame(4, $this->s3Client()->headObject(['Bucket' => $this->s3Bucket, 'Key' => $this->s3RootFolder . '/2026/10/hero.jpg'])->get('ContentLength'), 'In the root folder');

    $this->build(['file']);

    $files = $this->fileNodes();
    self::assertSame(['s3://2026/10/hero.jpg', 's3://stray.pdf'], \array_keys($files), 'Read back as S3 file nodes, without the derivative');
    self::assertSame(Source\FileSystem\S3FileNode::FILE_SYSTEM, $files['s3://2026/10/hero.jpg']['fileSystem']);
    self::assertSame('s3', $files['s3://2026/10/hero.jpg']['scheme']);
    self::assertTrue($files['s3://2026/10/hero.jpg']['present']);
    self::assertSame(4, $files['s3://2026/10/hero.jpg']['size']);
    self::assertFalse($files['s3://2026/10/hero.jpg'][Bridge\Source\DrupalFileSystemSource::ORPHANED]);
    self::assertTrue($files['s3://stray.pdf'][Bridge\Source\DrupalFileSystemSource::ORPHANED]);
    self::assertSame(Id\NodeId::list([self::nodeId($file), $hero]), $this->path(self::nodeId($file), Id\NodeId::of($hero)));
  }

  /**
   * Tests that the bucket is listed, not the s3fs metadata cache.
   *
   * A file in the bucket that the cache does not know is a file node. A file the cache knows that is not in the bucket
   * is not: the file entity of that file has no edge to a file node.
   */
  public function testCache(): void {
    $this->s3Client()->putObject(['Bucket' => $this->s3Bucket, 'Key' => $this->s3RootFolder . '/uncached.pdf', 'Body' => 'uncached']);
    self::assertFalse(\file_exists('s3://uncached.pdf'), 's3fs reads the cache');
    $this->container->get('database')->insert('s3fs_file')->fields([
      'uri' => 's3://cached.pdf',
      'filesize' => 6,
      'timestamp' => \time(),
      'dir' => 0,
      'version' => '',
    ])->execute();
    self::assertTrue(\file_exists('s3://cached.pdf'), 's3fs reads the cache');
    $cached = File::create(['uri' => 's3://cached.pdf']);
    $cached->save();
    $uncached = File::create(['uri' => 's3://uncached.pdf']);
    $uncached->save();

    self::assertNull($this->fileSystems()->get('s3')->file(Source\FileSystem\FileUri::parse('s3://cached.pdf')));
    self::assertSame(8, $this->fileSystems()->get('s3')->file(Source\FileSystem\FileUri::parse('s3://uncached.pdf'))?->size);

    $this->build(['file']);

    $files = $this->fileNodes();
    self::assertSame(['s3://uncached.pdf'], \array_keys($files));
    self::assertTrue($files['s3://uncached.pdf']['present']);
    $node = (string) $this->fileSystems()->node('s3://uncached.pdf')?->id();
    self::assertSame(Id\NodeId::list([self::nodeId($uncached), $node]), $this->path(self::nodeId($uncached), Id\NodeId::of($node)));
    self::assertNull($this->path(self::nodeId($cached), Id\NodeId::of((string) $this->fileSystems()->node('s3://cached.pdf')?->id())));
  }

  /**
   * Tests that the s3:// scheme lists only the root folder.
   */
  public function testRootFolder(): void {
    file_put_contents('s3://inside.txt', 'inside');
    $outside = 'kernel-s3fs-outside-' . $this->randomMachineName() . '.txt';
    $this->outside[] = $outside;
    $this->s3Client()->putObject(['Bucket' => $this->s3Bucket, 'Key' => $outside, 'Body' => 'outside']);

    $uris = \array_map(static fn (Source\FileSystem\FileInfo $file): string => (string) $file->uri, \iterator_to_array($this->fileSystems()->get('s3')->files(), FALSE));
    self::assertSame(['s3://inside.txt'], $uris);
  }

  /**
   * Tests that s3fs is a separate feature.
   *
   * When the s3fs feature is disabled, the scheme is not a file system, and the files on disk stay.
   */
  public function testFeatures(): void {
    self::assertSame(['public', 's3'], $this->schemes());

    $this->disableFeatures([Bridge\Source\EventListener\S3fsFilesListener::ID]);
    self::assertSame(['public'], $this->schemes());
    self::assertSame([], $this->schemeLabels(Source\FileSystem\S3FileNode::FILE_SYSTEM));
    self::assertTrue($this->container->get(GraphFacets::class)->find(Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\S3FileNode::FILE_SYSTEM]))->isEmpty());

    $this->disableFeatures([Bridge\Source\EventListener\LocalFilesListener::ID, Bridge\Source\EventListener\FlysystemFilesListener::ID]);
    self::assertSame(['s3'], $this->schemes());

    $this->disableFeatures([Bridge\Source\EventListener\LocalFilesListener::ID, Bridge\Source\EventListener\FlysystemFilesListener::ID, Bridge\Source\EventListener\S3fsFilesListener::ID]);
    self::assertSame([], $this->schemes());
  }

  /**
   * Tests that without a bucket, s3fs has no file system.
   */
  public function testNoBucket(): void {
    $this->config('s3fs.settings')->set('bucket', '')->save();
    $this->container->get('kernel')->rebuildContainer();

    self::assertSame(['public'], $this->schemes());
  }

  /**
   * Tests that the File systems page lists the scheme as an S3 bucket, with what the filter skips.
   */
  public function testFileSystemsPage(): void {
    $rows = GraphFileSystemsController::create(\Drupal::getContainer())->fileSystems()->fileSystems;

    self::assertSame(['public', 's3'], \array_column($rows, 'scheme'));
    [, $s3] = $rows;
    self::assertSame('S3 bucket', (string) $s3['type']);
    self::assertSame(['.htaccess', 'styles'], $s3['paths']);
    self::assertSame(Bridge\File\DrupalFileFilter::CODE, $s3['globs']);
    $html = $this->fileSystemsPage();
    self::assertStringContainsString('<code>s3://</code>', $html);
    self::assertStringContainsString('S3 bucket', $html);
  }

  /**
   * Tests that s3fs stores the public files, in the public folder of the root folder.
   *
   * The public scheme is an S3 file system, not a directory on disk, and the s3:// scheme skips the public folder, as
   * s3fs does.
   */
  public function testPublic(): void {
    $this->setSetting('s3fs.use_s3_for_public', TRUE);
    $this->container->get('kernel')->rebuildContainer();
    self::assertInstanceOf(Source\FileSystem\S3FileSystem::class, $this->fileSystems()->get('public'));
    self::assertInstanceOf(Source\FileSystem\S3FileSystem::class, $this->fileSystems()->get('s3'));
    self::assertEqualsCanonicalizing(['public', 's3'], $this->schemes());
    self::assertSame([], $this->schemeLabels(Source\FileSystem\LocalFileNode::FILE_SYSTEM), 'The public files are not on disk');
    self::assertEqualsCanonicalizing(['public://', 's3://'], $this->schemeLabels(Source\FileSystem\S3FileNode::FILE_SYSTEM));

    file_put_contents('public://2026/brochure.pdf', 'brochure');
    file_put_contents('public://styles/thumbnail/public/2026/hero.jpg', 'small');
    file_put_contents('s3://2026/hero.jpg', 'hero');
    self::assertSame(8, $this->s3Client()->headObject(['Bucket' => $this->s3Bucket, 'Key' => $this->s3RootFolder . '/s3fs-public/2026/brochure.pdf'])->get('ContentLength'), 'In the public folder');
    $file = File::create(['uri' => 'public://2026/brochure.pdf']);
    $file->save();

    $this->build(['file']);

    $files = $this->fileNodes();
    self::assertSame(['public://2026/brochure.pdf', 's3://2026/hero.jpg'], \array_keys($files), 'The public folder is not also in s3://');
    self::assertSame(Source\FileSystem\S3FileNode::FILE_SYSTEM, $files['public://2026/brochure.pdf']['fileSystem']);
    self::assertFalse($files['public://2026/brochure.pdf'][Bridge\Source\DrupalFileSystemSource::ORPHANED]);
    $brochure = (string) $this->fileSystems()->node('public://2026/brochure.pdf')?->id();
    self::assertSame(Id\NodeId::list([self::nodeId($file), $brochure]), $this->path(self::nodeId($file), Id\NodeId::of($brochure)));

    $rows = \array_column(GraphFileSystemsController::create(\Drupal::getContainer())->fileSystems()->fileSystems, NULL, 'scheme');
    self::assertSame('S3 bucket', (string) $rows['public']['type']);
    self::assertSame(['.htaccess', 'styles', 's3fs-public'], $rows['s3']['paths']);
    self::assertNotContains('s3fs-public', $rows['public']['paths']);
  }

  /**
   * Tests that s3fs stores the private files, in the private folder of the root folder.
   */
  public function testPrivate(): void {
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    $this->setSetting('s3fs.use_s3_for_private', TRUE);
    $this->config('s3fs.settings')->set('private_folder', 'secret')->save();
    $this->container->get('kernel')->rebuildContainer();
    self::assertInstanceOf(Source\FileSystem\S3FileSystem::class, $this->fileSystems()->get('private'));
    self::assertInstanceOf(Source\FileSystem\LocalFileSystem::class, $this->fileSystems()->get('public'));

    file_put_contents('private://contract.pdf', 'contract');
    file_put_contents('s3://open.pdf', 'open');
    self::assertSame(8, $this->s3Client()->headObject(['Bucket' => $this->s3Bucket, 'Key' => $this->s3RootFolder . '/secret/contract.pdf'])->get('ContentLength'), 'In the private folder');

    $this->build(['file']);

    self::assertSame(['private://contract.pdf', 's3://open.pdf'], \array_keys($this->fileNodes()));
    $rows = \array_column(GraphFileSystemsController::create(\Drupal::getContainer())->fileSystems()->fileSystems, NULL, 'scheme');
    self::assertSame(['.htaccess', 'styles', 'secret'], $rows['s3']['paths']);
  }

  /**
   * Tests that a link to a file in the bucket, as s3fs makes the URL, is a link to the file.
   *
   * A path on the site is never a file in the bucket, though the path is the same as the path of the file URL.
   */
  public function testFileUrls(): void {
    $this->setSetting('s3fs.use_s3_for_public', TRUE);
    $this->container->get('kernel')->rebuildContainer();
    $urls = $this->container->get(Bridge\File\DrupalFileUrls::class);
    $generator = $this->container->get('file_url_generator');

    $s3 = $generator->generateAbsoluteString('s3://2026/hero.jpg');
    self::assertStringContainsString('/' . $this->s3Bucket . '/' . $this->s3RootFolder . '/2026/hero.jpg', $s3);
    self::assertSame('s3://2026/hero.jpg', (string) $urls->uri($s3));
    $public = $generator->generateAbsoluteString('public://2026/brochure.pdf');
    self::assertSame('public://2026/brochure.pdf', (string) $urls->uri($public));
    self::assertNull($urls->uri(Url::parse($s3)?->getPath() ?? ''));
    self::assertNull($urls->uri('/node/1'));
  }

  /**
   * Gets the props of each S3 file node of the graph, by uri.
   *
   * @phpstan-return array<string, array<string, mixed>>
   */
  private function fileNodes(): array {
    $files = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Source\FileSystem\S3FileNode) {
        $files[(string) $node->uri()] = $props->toArray();
      }
    }
    \ksort($files);
    return $files;
  }

  /**
   * Renders the File systems page.
   */
  private function fileSystemsPage(): string {
    $page = GraphFileSystemsController::create(\Drupal::getContainer())->page();
    return (string) $this->container->get('renderer')->renderInIsolation($page);
  }

  /**
   * @return list<string>
   *   The schemes of the file systems.
   */
  private function schemes(): array {
    return \array_keys(\iterator_to_array($this->fileSystems()));
  }

  private function fileSystems(): Source\FileSystem\FileSystems {
    return $this->container->get(Source\FileSystem\FileSystems::class);
  }

  /**
   * Gets the labels of the narrower facets of a kind of file system, which are the schemes.
   *
   * @phpstan-return list<string>
   */
  private function schemeLabels(string $fileSystem): array {
    $children = $this->container->get(GraphFacets::class)->find(Filter\Selector::ofProps(['fileSystem' => $fileSystem]))->last()?->children->toArray() ?? [];

    return \array_map(static fn (Source\Facet\Facet $facet): string => $facet->label(), $children);
  }

}
