<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use AsyncAws\S3\Exception\BucketAlreadyOwnedByYouException;
use AsyncAws\S3\S3Client;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Dpi\Graph\Tests;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\file\Entity\File;
use Drupal\flysystem\StreamWrapper\FlysystemStreamWrapper;
use Drupal\graph\Controller\GraphFileSystemsController;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphFacets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Uri\WhatWg\Url;
use function Safe\file_put_contents;

/**
 * Tests the files of a Flysystem scheme, s3://, in a bucket on an S3 server.
 *
 * The server is S3_TEST_URL (http://key:secret@host:port/bucket, set in phpunit.xml.dist), RustFS in DDEV and in CI.
 * Without S3, the test is skipped. Each test has a separate prefix in the bucket, emptied after the test.
 */
#[CoversClass(Bridge\File\DrupalFileSystems::class)]
#[CoversClass(Source\FileSystem\FlysystemFileSystem::class)]
#[CoversClass(GraphFileSystemsController::class)]
#[CoversClass(Pinto\GraphFileSystems::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class FlysystemFilesTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  protected static $modules = [
    'system',
    'user',
    'file',
    'image',
    'key',
    'flysystem',
    'pinto',
    'graph',
  ];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // The service drupal/flysystem adds for a scheme in $settings['flysystem'], and the graph_dev module adds for the
    // s3:// scheme of a config entity.
    $container->setDefinition('stream_wrapper.flysystem.s3', (new Definition(FlysystemStreamWrapper::class))
      ->setPublic(TRUE)
      ->addMethodCall('setFactory', [new Reference('flysystem.filesystem_factory')])
      ->addTag('stream_wrapper', ['scheme' => 's3']));
  }

  protected function setUp(): void {
    $url = Tests\Env::get('S3_TEST_URL');
    if ($url === NULL) {
      self::markTestSkipped('S3_TEST_URL is not set');
    }
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installConfig(['system', 'file']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    $parsed = Url::parse($url);
    self::assertNotNull($parsed);
    $endpoint = \sprintf('%s://%s:%d', $parsed->getScheme(), $parsed->getAsciiHost() ?? '', $parsed->getPort() ?? 80);
    $bucket = \trim($parsed->getPath(), '/');
    $credentials = ['key' => \rawurldecode($parsed->getUsername() ?? ''), 'secret' => \rawurldecode($parsed->getPassword() ?? '')];
    try {
      (new S3Client(['endpoint' => $endpoint, 'pathStyleEndpoint' => 'true', 'region' => 'us-east-1', 'accessKeyId' => $credentials['key'], 'accessKeySecret' => $credentials['secret']]))
        ->createBucket(['Bucket' => $bucket])->resolve();
    }
    catch (BucketAlreadyOwnedByYouException) {
    }

    $this->container->get('entity_type.manager')->getStorage('flysystem_filesystem')->create([
      'id' => 's3',
      'label' => 'S3',
      'driver' => 's3',
      'public_url_base' => '',
      'writable' => TRUE,
      'config' => [
        'bucket' => $bucket,
        'region' => 'us-east-1',
        'prefix' => 'kernel-' . $this->randomMachineName(),
        'endpoint' => $endpoint,
        'path_style_endpoint' => TRUE,
        'send_chunked_body' => FALSE,
        'default_visibility' => 'private',
        'credentials' => $credentials,
      ],
    ])->save();
    // The wrapper service passes the factory to the PHP instances of the wrapper once the service is created. Drupal
    // creates the service before using the scheme, but the PHP file functions do not.
    $this->container->get('stream_wrapper_manager')->getViaScheme('s3');
  }

  protected function tearDown(): void {
    if (Tests\Env::get('S3_TEST_URL') !== NULL) {
      $this->container->get('flysystem.filesystem_factory')->getFilesystem('s3')->deleteDirectory('');
    }
    parent::tearDown();
  }

  /**
   * Tests that the scheme is a separate file system, a type of file node apart from the files on disk.
   */
  public function testScheme(): void {
    self::assertInstanceOf(Source\FileSystem\FlysystemFileSystem::class, $this->fileSystems()->get('s3'));

    self::assertSame(['s3://'], $this->schemeLabels(Source\FileSystem\FlysystemFileNode::FILE_SYSTEM));
    self::assertNotContains('s3://', $this->schemeLabels(Source\FileSystem\LocalFileNode::FILE_SYSTEM));
    self::assertSame('Flysystem file', $this->container->get(GraphFacets::class)->find(Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM]))->last()?->label());
  }

  /**
   * Tests that a file entity of the scheme has an edge to the file in the bucket.
   *
   * A file without an entity is orphaned, and the report lists that file. Image style derivatives are skipped.
   */
  public function testFileEntities(): void {
    file_put_contents('s3://2026/10/hero.jpg', 'hero');
    file_put_contents('s3://stray.pdf', 'stray');
    file_put_contents('s3://styles/thumbnail/s3/2026/10/hero.jpg', 'small');
    $file = File::create(['uri' => 's3://2026/10/hero.jpg']);
    $file->save();
    $fileSystems = $this->fileSystems();
    $hero = (string) $fileSystems->node('s3://2026/10/hero.jpg')?->id();

    $this->build(['file']);

    $files = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Source\FileSystem\FlysystemFileNode) {
        $files[(string) $node->uri()] = $props->toArray();
      }
    }
    \ksort($files);
    self::assertSame(['s3://2026/10/hero.jpg', 's3://stray.pdf'], \array_keys($files), 'Read back as Flysystem file nodes, without the derivative');
    self::assertSame(Source\FileSystem\FlysystemFileNode::FILE_SYSTEM, $files['s3://2026/10/hero.jpg']['fileSystem']);
    self::assertSame('s3', $files['s3://2026/10/hero.jpg']['scheme']);
    self::assertTrue($files['s3://2026/10/hero.jpg']['present']);
    self::assertSame(4, $files['s3://2026/10/hero.jpg']['size']);
    self::assertFalse($files['s3://2026/10/hero.jpg'][Bridge\Source\DrupalFileSystemSource::ORPHANED]);
    self::assertTrue($files['s3://stray.pdf'][Bridge\Source\DrupalFileSystemSource::ORPHANED]);
    self::assertSame(Id\NodeId::list([self::nodeId($file), $hero]), $this->path(self::nodeId($file), Id\NodeId::of($hero)));
  }

  /**
   * Tests that files on disk and files in Flysystem are separate features.
   *
   * When the Flysystem feature is turned off, the scheme is not a file system, and the files on disk stay.
   */
  public function testFeatures(): void {
    self::assertSame(['public', 's3'], $this->schemes());

    $this->disableFeatures([Bridge\Source\EventListener\FlysystemFilesListener::ID]);
    self::assertSame(['public'], $this->schemes());
    self::assertSame([], $this->schemeLabels(Source\FileSystem\FlysystemFileNode::FILE_SYSTEM));
    self::assertTrue($this->container->get(GraphFacets::class)->find(Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\FlysystemFileNode::FILE_SYSTEM]))->isEmpty());

    $this->disableFeatures([Bridge\Source\EventListener\LocalFilesListener::ID]);
    self::assertSame(['s3'], $this->schemes());

    $this->disableFeatures([Bridge\Source\EventListener\LocalFilesListener::ID, Bridge\Source\EventListener\FlysystemFilesListener::ID]);
    self::assertSame([], $this->schemes());
  }

  /**
   * Tests that the File systems page lists each file system, by scheme and type, with what the filter skips.
   *
   * The page lists no file system when the features are disabled.
   */
  public function testFileSystemsPage(): void {
    $rows = GraphFileSystemsController::create($this->container)->fileSystems()->fileSystems;

    self::assertSame(['public', 's3'], \array_column($rows, 'scheme'));
    [$public, $s3] = $rows;
    self::assertSame('Local directory', (string) $public['type']);
    self::assertSame('Flysystem', (string) $s3['type']);
    // The config export directory of a Kernel test is in the public files.
    self::assertSame(['.htaccess', 'styles', 'css', 'js', 'php', 'translations', 'config/sync'], $public['paths']);
    self::assertSame(['.htaccess', 'styles'], $s3['paths']);
    self::assertSame(Bridge\File\DrupalFileFilter::CODE, $s3['globs']);
    self::assertSame([], $s3['only']);
    $html = $this->fileSystemsPage();
    self::assertStringContainsString('<code>s3://</code>', $html);
    self::assertStringContainsString('<dd><code>*.php</code>, <code>*.phtml</code>', $html);

    $this->disableFeatures([Bridge\Source\EventListener\LocalFilesListener::ID, Bridge\Source\EventListener\FlysystemFilesListener::ID]);
    self::assertSame([], GraphFileSystemsController::create($this->container)->fileSystems()->fileSystems);
    $html = $this->fileSystemsPage();
    self::assertStringContainsString('No file systems', $html);
  }

  /**
   * Renders the File systems page.
   */
  private function fileSystemsPage(): string {
    $page = GraphFileSystemsController::create($this->container)->page();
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
