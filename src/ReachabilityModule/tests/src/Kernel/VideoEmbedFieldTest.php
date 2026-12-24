<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Fetch\FetchResult;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrl;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the videos of the fields of the Video Embed Field module in the Media report.
 *
 * A page has a video in a video embed field. The video is a media use of the URL, with the page as the origin, so the
 * URL is fetched through oEmbed and listed in the Media report.
 */
#[Attributes\CoversClass(GraphUrls::class)]
#[Attributes\CoversClass(Reports\EntityUrls::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class VideoEmbedFieldTest extends KernelTestBase {

  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

  private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

  private const VIMEO = 'https://vimeo.com/76979871';

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'link',
    'media',
    'node',
    'text',
    'filter',
    'pinto',
    'video_embed_field',
    'graph',
    'sm',
    'reachability',
  ];

  /**
   * The store of the `site` graph.
   */
  private AdapterGraphStore $default;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
    // KernelTestBase registers a lock backend that grants every lock, so the sync lock is never held.
    $container->register('lock', DatabaseLockBackend::class)->addArgument(new Reference('database'));
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'graph', 'reachability']);

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'field_video', 'entity_type' => 'node', 'type' => 'video_embed_field'])->save();
    FieldConfig::create(['field_name' => 'field_video', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Video'])->save();
    FieldStorageConfig::create(['field_name' => 'field_related', 'entity_type' => 'node', 'type' => 'entity_reference', 'settings' => ['target_type' => 'node']])->save();
    FieldConfig::create(['field_name' => 'field_related', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Related'])->save();

    $default = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $default);
    $this->default = $default;
    $this->default->ensureSchema();
    $this->letVisitorsView();

    $site = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'updates' => GraphUpdates::Live->value]);
    $site->setSources(['drupal-entities'])->save();
    $this->config('graph.settings')->set('default-graph', 'site')->save();
    // The graph enables the features enabled by default, in the rebuilt container.
    $this->container->get('kernel')->rebuildContainer();
    $this->container->get('router.builder')->rebuild();
  }

  protected function tearDown(): void {
    $this->default->drop();
    parent::tearDown();
  }

  /**
   * Tests that the video of a field is a media use of the URL, with the content as the origin.
   *
   * A remote video media item is of the same video, so the URL has two media origins.
   */
  public function testUses(): void {
    $page = Node::create(['type' => 'page', 'title' => 'Talks', 'field_video' => 'https://youtu.be/dQw4w9WgXcQ?t=42']);
    $page->save();
    $type = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    $video = Media::create(['bundle' => 'remote_video', 'name' => 'Keynote', (string) $type->getSource()->getSourceFieldDefinition($type)?->getName() => self::VIDEO]);
    $video->save();
    $this->sync();

    self::assertSame([self::VIDEO => ['link' => 0, 'media' => 1]], $this->uses(TrackedUrls::TABLE, 'url'));
    self::assertSame([
      'drupal:entity:media:' . $video->id() => ['link' => 0, 'media' => 1],
      'drupal:entity:node:' . $page->id() => ['link' => 0, 'media' => 1],
    ], $this->uses(TrackedUrls::ORIGIN_TABLE, 'origin'));

    // Without the video, the page is no longer an origin.
    $page->set('field_video', NULL)->save();
    $this->sync();
    self::assertSame(['drupal:entity:media:' . $video->id() => ['link' => 0, 'media' => 1]], $this->uses(TrackedUrls::ORIGIN_TABLE, 'origin'));
  }

  /**
   * Tests that the Reachability tab of the content lists the video, with the status of the oEmbed fetch.
   */
  public function testEntityTab(): void {
    $page = Node::create(['type' => 'page', 'title' => 'Talks', 'field_video' => self::VIMEO]);
    $page->save();
    $this->sync();
    $hash = TrackedUrl::hash(self::VIMEO);
    $this->container->get(Fetches::class)->record($hash, FetchKind::Media, FetchResult::response(404), \DateTimeImmutable::createFromTimestamp(1767225600), 10);

    $this->setUpCurrentUser([], ['access content', 'access reachability media report']);
    $content = (string) $this->request('/node/' . $page->id() . '/reachability')->getContent();
    self::assertStringContainsString('href="' . self::VIMEO . '"', $content);
    self::assertStringContainsString('reachability-status--warning', $content);
    self::assertStringContainsString('/admin/reports/reachability/media/history/' . $hash, $content);
  }

  /**
   * Handles a request to a path, as the current user.
   */
  private function request(string $path): Response {
    $kernel = $this->container->get('http_kernel');
    self::assertInstanceOf(HttpKernelInterface::class, $kernel);

    return $kernel->handle(Request::create($path));
  }

  /**
   * Gets the uses of each row of the URL table or the origin table.
   *
   * @return array<string, array{link: int, media: int}>
   *   The uses, keyed by the value of $key, in the order of $key.
   *
   * @phpstan-impure
   */
  private function uses(string $table, string $key): array {
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $uses = [];
    foreach ($database->select($table, 't')->fields('t', [$key, 'link', 'media'])->orderBy($key)->execute() ?? [] as $row) {
      $row = (array) $row;
      $uses[(string) $row[$key]] = ['link' => (int) $row['link'], 'media' => (int) $row['media']];
    }

    return $uses;
  }

  /**
   * Syncs the URL table with the graph.
   */
  private function sync(): void {
    self::assertNotNull($this->container->get(UrlSync::class)->sync());
  }

}
