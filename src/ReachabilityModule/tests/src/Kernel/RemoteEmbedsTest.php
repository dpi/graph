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
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Tests the uses of the URLs of the embed modules.
 *
 * The modules are YouTube Field, Iframe, URL Embed and CKEditor Media Embed. A video of a YouTube field and a URL that
 * a text embeds are media uses of the URL, with the content as the origin, so the URL is fetched through oEmbed. The
 * page of an iframe field is a link use.
 */
#[Attributes\CoversClass(GraphUrls::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class RemoteEmbedsTest extends KernelTestBase {

  use GraphStoreTrait;

  private const YOUTUBE = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

  private const VIMEO = 'https://vimeo.com/76979871';

  private const POST = 'https://example.org/posts/1';

  private const MAP = 'https://maps.example.org/embed?place=12';

  protected static $modules = [
    'system',
    'user',
    'field',
    'link',
    'node',
    'text',
    'filter',
    'pinto',
    'embed',
    'url_embed',
    'ckeditor_media_embed',
    'youtube',
    'iframe',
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
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    // The filter of CKEditor Media Embed is built with every format, and needs the embed provider of the module
    // settings.
    $this->installConfig(['ckeditor_media_embed']);
    $this->installConfig(['field', 'system', 'node', 'filter', 'graph', 'reachability']);

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    foreach (['field_video' => 'youtube', 'field_frame' => 'iframe', 'body' => 'text_long'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'page', 'label' => $name])->save();
    }
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();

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
   * Tests that an embed is a media use of the URL and an iframe is a link use, with the content as the origin.
   *
   * A page has a video in a YouTube field, a text that embeds a Vimeo video with URL Embed and a post with CKEditor
   * Media Embed, and a map in an iframe field.
   */
  public function testUses(): void {
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'field_video' => ['input' => 'https://youtu.be/dQw4w9WgXcQ?t=42', 'video_id' => 'dQw4w9WgXcQ'],
      'field_frame' => ['url' => self::MAP],
      'body' => [
        'value' => '<drupal-url data-embed-url="https://player.vimeo.com/video/76979871"></drupal-url><figure class="media"><oembed url="' . self::POST . '"></oembed></figure>',
        'format' => 'full_html',
      ],
    ]);
    $page->save();
    $this->sync();

    self::assertSame([
      self::POST => ['link' => 0, 'media' => 1],
      self::MAP => ['link' => 1, 'media' => 0],
      self::VIMEO => ['link' => 0, 'media' => 1],
      self::YOUTUBE => ['link' => 0, 'media' => 1],
    ], $this->uses(TrackedUrls::TABLE, 'url'));
    // The origin table has a row for each URL of the page.
    self::assertSame(['drupal:entity:node:' . $page->id()], \array_keys($this->uses(TrackedUrls::ORIGIN_TABLE, 'origin')));

    // Without the embeds and the iframe, the page is no longer an origin.
    $page->set('field_video', NULL)->set('field_frame', NULL)->set('body', NULL)->save();
    $this->sync();
    self::assertSame([], $this->uses(TrackedUrls::ORIGIN_TABLE, 'origin'));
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
