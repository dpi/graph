<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Props\EdgeProps;
use Dpi\Graph\Props\NodeProps;
use Dpi\Graph\Source\Remote\RemoteNode;
use Dpi\Graph\Source\Remote\RemoteUrls;
use Dpi\Graph\Sync\Origins;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\graph\Entity\Graph;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\Command\ReachabilityResetCommand;
use Drupal\reachability\Command\ReachabilitySyncCommand;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Hook\ReachabilityRequirements;
use Drupal\reachability\Messenger\SyncUrls\SyncUrls;
use Drupal\reachability\Messenger\SyncUrls\SyncUrlsHandler;
use Drupal\reachability\Schedule\CheckpointState;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Sync\NoGraphException;
use Drupal\reachability\Sync\StateReset;
use Drupal\reachability\Sync\SyncState;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Sync\UrlSyncResult;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrl;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use function Safe\preg_split;

/**
 * Tests syncing the URL table with the URLs of other sites in the graph.
 *
 * The graph has remote nodes, a URL of the site and a file. Only the remote nodes on hosts other than the site's are
 * tracked.
 */
#[Attributes\CoversClass(UrlSync::class)]
#[Attributes\CoversClass(GraphUrls::class)]
#[Attributes\CoversClass(TrackedUrls::class)]
#[Attributes\CoversClass(CheckedGraph::class)]
#[Attributes\CoversClass(SyncState::class)]
#[Attributes\CoversClass(SyncUrlsHandler::class)]
#[Attributes\CoversClass(ReachabilityRequirements::class)]
#[Attributes\CoversClass(ReachabilitySettings::class)]
#[Attributes\CoversClass(ReachabilitySyncCommand::class)]
#[Attributes\CoversClass(ReachabilityResetCommand::class)]
#[Attributes\CoversClass(StateReset::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class UrlSyncTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  protected static $modules = [
    'system',
    'user',
    'pinto',
    'graph',
    'sm',
    'reachability',
  ];

  /**
   * The store of the `site` graph.
   */
  private GraphStoreInterface $store;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
    // KernelTestBase registers a lock backend that grants every lock, so the sync lock is never held.
    $container->register('lock', DatabaseLockBackend::class)->addArgument(new Reference('database'));
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    $this->installConfig(['system', 'graph', 'reachability']);
    $this->config('graph.settings')
      ->set('default-graph', 'site')
      ->set('base-urls', ['https://www.site.example/'])
      ->save();
    // The graph of the `drupal` connection outlives the test, so each test has a namespace of its own, dropped in
    // tearDown().
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'reachability_' . \bin2hex(\random_bytes(4))]);
    $graph->save();
    $this->store = $this->service(CheckedGraph::class)->store($graph);
    $this->store->ensureSchema();
  }

  protected function tearDown(): void {
    // The tables of the namespace are dropped, so a later test in the same database does not list the namespace.
    if ($this->store instanceof AdapterGraphStore) {
      $this->store->drop();
    }
    parent::tearDown();
  }

  /**
   * Tests that the installed settings are valid for the schema.
   */
  public function testSettings(): void {
    $this->assertConfigSchemaByName('reachability.settings');
    $settings = $this->service(ReachabilitySettings::class);
    self::assertNull($settings->graph());
    self::assertSame(86400, $settings->syncInterval());

    $this->config('reachability.settings')->set('graph', 'other')->set('sync-interval', -1)->save();
    self::assertSame('other', $settings->graph());
    self::assertSame(ReachabilitySettings::DEFAULT_SYNC_INTERVAL, $settings->syncInterval());
  }

  /**
   * Tests that a sync adds the URLs of remote nodes, normalised, each once.
   *
   * Two links to one page are one URL. The site's own URL, written as a link to another site, is skipped, as are the
   * URL node and the file node, which are not remote nodes, and a URL that no content links to or embeds.
   */
  public function testSync(): void {
    $this->addRemote('http://Example.com/foo/?utm_source=news#top');
    $this->addRemote('https://example.com/foo');
    $this->addRemote('https://docs.example.com/bar');
    $this->addRemote('https://youtu.be/dQw4w9WgXcQ?si=abc');
    $this->addRemote('https://www.site.example/about');
    $this->store->upsertNode(NodeId::of('drupal:url:abc'), NodeProps::of(['type' => 'url', 'url' => 'https://www.site.example/node/1']));
    $this->store->upsertNode(NodeId::of('file:public:abc'), NodeProps::of(['type' => 'file', 'uri' => 'public://a.png']));
    // A remote node that only the URL as written leads to has no use, so the URL is skipped.
    $resource = (new RemoteUrls())->resource('https://unused.example.net/');
    self::assertNotNull($resource);
    $unused = RemoteNode::of($resource);
    $this->store->upsertNode($unused->id(), $unused->props());
    $this->store->upsertNode(NodeId::of('drupal:verbatim-link:abc'), NodeProps::of(['type' => 'test']));
    $this->store->connect(NodeId::of('drupal:verbatim-link:abc'), $unused->id(), EdgeProps::of(['relation' => 'normalised']));

    $before = $this->container->get('datetime.time')->getCurrentTime();
    $result = $this->sync();
    $after = $this->container->get('datetime.time')->getCurrentTime();
    self::assertSame(['site', 3, 0, 0, 3], [$result->graph, $result->added, $result->removed, $result->unchanged, $result->total()]);
    self::assertSame([
      'https://docs.example.com/bar' => ['docs.example.com', 'web'],
      'https://example.com/foo' => ['example.com', 'web'],
      'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => ['www.youtube.com', 'youtube'],
    ], $this->rows());
    $created = $this->container->get('database')->select(TrackedUrls::TABLE, 'u')->fields('u', ['created'])->execute()?->fetchCol();
    // The sync can cross a second, so each time is between the times before and after the sync.
    $created = \array_map(\intval(...), $created ?? []);
    self::assertCount(3, $created);
    self::assertCount(1, \array_unique($created), 'One time for every URL of a sync');
    self::assertGreaterThanOrEqual($before, $created[0]);
    self::assertLessThanOrEqual($after, $created[0]);
    self::assertSame(3, $this->service(TrackedUrls::class)->count());

    $byHost = \iterator_to_array($this->service(TrackedUrls::class)->byHost('example.com'), FALSE);
    self::assertSame(['https://example.com/foo'], \array_map(static fn(TrackedUrl $url): string => $url->url, $byHost));
    self::assertNotNull($this->service(SyncState::class)->lastSync());

    // A second sync changes nothing.
    $result = $this->sync();
    self::assertSame([0, 0, 3], [$result->added, $result->removed, $result->unchanged]);
  }

  /**
   * Tests that a URL is removed once no remote node has the URL.
   */
  public function testRemoved(): void {
    $page = $this->addRemote('https://example.com/foo');
    $video = $this->addRemote('https://youtu.be/dQw4w9WgXcQ');
    $this->sync();

    $this->store->deleteNode($page->id());
    $result = $this->sync();
    self::assertSame([0, 1, 1], [$result->added, $result->removed, $result->unchanged]);
    self::assertSame(['https://www.youtube.com/watch?v=dQw4w9WgXcQ'], \array_keys($this->rows()));

    $this->store->deleteNode($video->id());
    $result = $this->sync();
    self::assertSame([0, 1, 0], [$result->added, $result->removed, $result->total()]);
    self::assertSame([], $this->rows());
  }

  /**
   * Tests that a sync records the origins of each URL, and keeps the origins in sync.
   *
   * A URL that several remote nodes have has the origins of each node. An origin no remote node has any longer is
   * removed, and removing a URL removes the origins of the URL.
   */
  public function testOrigins(): void {
    $this->addRemote('https://example.com/foo#top', ['drupal:node:2', 'drupal:node:1']);
    // A remote node of the same URL, as a graph seeded before a change of the normalisation can have.
    $this->store->upsertNode(NodeId::of('remote:web:older'), NodeProps::of([
      'resourceType' => RemoteNode::RESOURCE_TYPE,
      'provider' => 'web',
      'resourceId' => 'older',
      'url' => 'https://example.com/foo/',
      'normalised' => TRUE,
      Origins::PROP => ['drupal:block_content:1', 'drupal:node:1'],
    ]));
    $this->linkTo(NodeId::of('remote:web:older'), ['drupal:block_content:1', 'drupal:node:1']);
    $this->addRemote('https://youtu.be/dQw4w9WgXcQ', ['drupal:media:5']);
    $this->addRemote('https://example.org/no-origins');

    $result = $this->sync();
    self::assertSame([3, 0], [$result->added, $result->changed]);
    self::assertSame([
      'https://example.com/foo' => ['drupal:block_content:1', 'drupal:node:1', 'drupal:node:2'],
      'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => ['drupal:media:5'],
    ], $this->origins());
    $urls = $this->service(TrackedUrls::class);
    self::assertSame(['https://example.com/foo'], \array_map(static fn(TrackedUrl $url): string => $url->url, \iterator_to_array($urls->byOrigin('drupal:node:1'), FALSE)));
    self::assertSame([], \iterator_to_array($urls->byOrigin('drupal:node:3'), FALSE));

    // An origin no longer links to the page, and another origin now does.
    $this->store->deleteNode(NodeId::of('remote:web:older'));
    $this->addRemote('https://example.com/foo', ['drupal:node:2', 'drupal:node:3']);
    $result = $this->sync();
    self::assertSame([0, 0, 1, 2], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    self::assertSame([
      'https://example.com/foo' => ['drupal:node:2', 'drupal:node:3'],
      'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => ['drupal:media:5'],
    ], $this->origins());

    // A second sync changes nothing.
    $result = $this->sync();
    self::assertSame([0, 3], [$result->changed, $result->unchanged]);
    $this->assertFingerprints();

    // Removing the video removes the origins of the video.
    $this->store->deleteNode(NodeId::of('remote:youtube:dQw4w9WgXcQ'));
    $result = $this->sync();
    self::assertSame([1, 0, 2], [$result->removed, $result->changed, $result->unchanged]);
    self::assertSame(['https://example.com/foo' => ['drupal:node:2', 'drupal:node:3']], $this->origins());
    $this->assertFingerprints();
  }

  /**
   * Tests that a sync saves the revision states of each URL and origin, limited to the states in the settings.
   *
   * A remote media URL gets the states of the content that uses the media item. The URL of a video in a video embed
   * field gets the states of the content with the field.
   */
  public function testRevisions(): void {
    $current = ['current' => TRUE];
    $draft = ['current' => FALSE, 'future' => TRUE];
    $both = ['current' => TRUE, 'future' => TRUE];
    $past = ['past' => TRUE, 'current' => FALSE];
    $this->addRevisionRemote('https://example.com/current', 'drupal:node:1', $current);
    $this->addRevisionRemote('https://example.com/draft', 'drupal:node:2', $draft);
    $this->addRevisionRemote('https://example.com/both', 'drupal:node:1', $both);
    $this->addRevisionRemote('https://example.com/past', 'drupal:node:3', $past);
    // A video of a media item that only a draft of node 4 uses. The edge from the media item to the URL has the states
    // of the media item, not of node 4.
    $this->addRevisionRemote('https://youtu.be/dQw4w9WgXcQ', 'drupal:entity:media:5', $current, 'remote-media');
    $this->store->upsertNode(NodeId::of('drupal:node:4'), NodeProps::of(['type' => 'test']));
    $this->store->connect(NodeId::of('drupal:node:4'), NodeId::of('drupal:entity:media:5'), EdgeProps::of(['relation' => 'reference'] + $draft));
    // A video in a video embed field of node 6, which only a draft of node 4 references. The URL has the states of the
    // edge from node 6, because node 6 shows the video whatever references node 6.
    $this->addRevisionRemote('https://vimeo.com/76979871', 'drupal:entity:node:6', $current, 'remote-media');
    $this->store->connect(NodeId::of('drupal:node:4'), NodeId::of('drupal:entity:node:6'), EdgeProps::of(['relation' => 'reference'] + $draft));

    // By default, current and future are recorded, so the URL that only a past revision links to is not tracked.
    self::assertSame(5, $this->sync()->added);
    self::assertSame([
      'https://example.com/both' => ['current', 'future'],
      'https://example.com/current' => ['current'],
      'https://example.com/draft' => ['future'],
      'https://vimeo.com/76979871' => ['current'],
      'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => ['future'],
    ], $this->revisions());
    $this->assertFingerprints();

    // Recording past tracks the URL of the past revision.
    $this->config('reachability.settings')->set('revisions', ['past', 'current', 'future'])->save();
    $result = $this->sync();
    self::assertSame([1, 0], [$result->added, $result->changed]);
    self::assertSame(['past'], $this->revisions()['https://example.com/past']);

    // After the draft is published, the URL is in the current revision.
    $this->store->disconnect(NodeId::of('drupal:node:2'), NodeId::of($this->remoteId('https://example.com/draft')));
    $this->store->connect(NodeId::of('drupal:node:2'), NodeId::of($this->remoteId('https://example.com/draft')), EdgeProps::of(['relation' => 'link'] + $current));
    $this->store->disconnect(NodeId::of('drupal:node:4'), NodeId::of('drupal:entity:media:5'));
    $this->store->connect(NodeId::of('drupal:node:4'), NodeId::of('drupal:entity:media:5'), EdgeProps::of(['relation' => 'reference'] + $current));
    $result = $this->sync();
    self::assertSame([0, 2], [$result->added, $result->changed]);
    self::assertSame(['current'], $this->revisions()['https://example.com/draft']);
    self::assertSame(['current'], $this->revisions()['https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    $this->assertFingerprints();

    // When future is not recorded, the URL that is only in a draft is removed.
    $this->config('reachability.settings')->set('revisions', ['current'])->save();
    $result = $this->sync();
    self::assertSame(1, $result->removed);
    self::assertArrayNotHasKey('https://example.com/past', $this->revisions());
    self::assertSame(['current'], $this->revisions()['https://example.com/both']);
  }

  /**
   * Tests a URL that several remote nodes have, with the nodes in different batches of a sync.
   *
   * The URL has the origins of each node, and a second sync changes nothing.
   */
  public function testOriginsAcrossBatches(): void {
    // A remote node of the URL, as a graph seeded before a change of the normalisation can have, read first.
    $this->store->upsertNode(NodeId::of('remote:web:older'), NodeProps::of([
      'resourceType' => RemoteNode::RESOURCE_TYPE,
      'provider' => 'web',
      'resourceId' => 'older',
      'url' => 'https://example.com/foo/',
      'normalised' => TRUE,
      Origins::PROP => ['drupal:block_content:1', 'drupal:node:1'],
    ]));
    $this->linkTo(NodeId::of('remote:web:older'), ['drupal:block_content:1', 'drupal:node:1']);
    for ($i = 0; $i < 1500; $i++) {
      $this->addRemote(\sprintf('https://example.net/%d', $i), ['drupal:node:other']);
    }
    $this->addRemote('https://example.com/foo#top', ['drupal:node:2', 'drupal:node:1']);

    $result = $this->sync();
    self::assertSame([1501, 0, 0, 0], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    self::assertSame(['drupal:block_content:1', 'drupal:node:1', 'drupal:node:2'], $this->origins()['https://example.com/foo'] ?? NULL);

    $result = $this->sync();
    self::assertSame([0, 0, 0, 1501], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    self::assertSame(['drupal:block_content:1', 'drupal:node:1', 'drupal:node:2'], $this->origins()['https://example.com/foo'] ?? NULL);
    self::assertEquals(0, $this->service(Connection::class)->select(TrackedUrls::SEEN_TABLE, 's')->countQuery()->execute()?->fetchField());
    $this->assertFingerprints();
  }

  /**
   * Tests that a sync gives each URL without a fetch state a fetch state due now, and makes the host due.
   *
   * A URL with a fetch state keeps it.
   */
  public function testRestoresFetchStates(): void {
    $this->addRemote('https://example.com/foo');
    $this->addRemote('https://example.com/bar');
    $this->addRemote('https://docs.example.org/baz');
    $this->sync();
    $database = $this->container->get('database');
    \assert($database instanceof Connection);
    $kept = TrackedUrl::hash('https://example.com/bar');
    $database->update(Fetches::STATE_TABLE)->fields(['started' => 5000])->condition('url_hash', $kept)->execute();
    $database->delete(Fetches::STATE_TABLE)->condition('url_hash', $kept, '<>')->execute();
    $database->delete(FetchHosts::TABLE)->execute();

    $result = $this->sync();
    self::assertSame([0, 0, 0, 3], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    $states = $database->select(Fetches::STATE_TABLE, 's')->fields('s', ['url_hash', 'started'])->execute()?->fetchAllKeyed() ?? [];
    \ksort($states);
    $expected = [
      TrackedUrl::hash('https://docs.example.org/baz') => '0',
      TrackedUrl::hash('https://example.com/foo') => '0',
      $kept => '5000',
    ];
    \ksort($expected);
    self::assertSame($expected, \array_map(\strval(...), $states));
    $hosts = $database->select(FetchHosts::TABLE, 'h')->fields('h', ['host', 'first_started'])->orderBy('host')->execute()?->fetchAllKeyed();
    self::assertSame(['docs.example.org' => '0', 'example.com' => '0'], \array_map(\strval(...), $hosts ?? []));
  }

  /**
   * Tests a sync of more URLs than one query writes, with some URLs changed in each way.
   *
   * The table and the origins stay the same as a sync from nothing would make them.
   */
  public function testManyUrls(): void {
    for ($i = 0; $i < 2500; $i++) {
      $this->addRemote(\sprintf('https://host%d.example.com/%d', $i % 7, $i), [\sprintf('drupal:node:%d', $i % 300), \sprintf('drupal:node:%d', $i % 11)]);
    }
    $result = $this->sync();
    self::assertSame([2500, 0, 0, 0], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    self::assertSame(2500, $this->service(TrackedUrls::class)->count());

    for ($i = 0; $i < 1200; $i++) {
      $this->store->deleteNode($this->addRemote(\sprintf('https://host%d.example.com/%d', $i % 7, $i))->id());
      $this->addRemote(\sprintf('https://host%d.example.com/%d', ($i + 1200) % 7, $i + 1200), ['drupal:node:other']);
    }
    $result = $this->sync();
    self::assertSame([0, 1200, 1200, 100], [$result->added, $result->removed, $result->changed, $result->unchanged]);
    self::assertCount(1300, $this->rows());
    self::assertSame(['drupal:node:other'], $this->origins()['https://host3.example.com/1200'] ?? NULL);
    self::assertSame(['drupal:node:0', 'drupal:node:2'], $this->origins()['https://host6.example.com/2400'] ?? NULL);
    $this->assertFingerprints();
  }

  /**
   * Tests the graph the URLs are read from.
   *
   * The `graph` setting chooses the graph, else the default graph. Without either, a sync fails.
   */
  public function testGraph(): void {
    $checked = $this->service(CheckedGraph::class);
    self::assertSame('site', $checked->graph()?->id());

    Graph::create(['id' => 'other', 'label' => 'Other', 'connection' => 'drupal', 'namespace' => 'reachability_other'])->save();
    $this->config('reachability.settings')->set('graph', 'other')->save();
    self::assertSame('other', $checked->graph()?->id());

    $this->config('reachability.settings')->set('graph', 'missing')->save();
    self::assertNull($checked->graph());

    $this->config('reachability.settings')->set('graph', NULL)->save();
    $this->config('graph.settings')->set('default-graph', NULL)->save();
    self::assertNull($checked->graph());
    $this->expectException(NoGraphException::class);
    $this->service(UrlSync::class)->sync();
  }

  /**
   * Tests that a sync is skipped while another sync runs.
   */
  public function testLocked(): void {
    $this->addRemote('https://example.com/foo');
    $this->holdLock();
    self::assertNull($this->service(UrlSync::class)->sync());
    self::assertSame([], $this->rows());
  }

  /**
   * Tests that a message without a graph fails without a retry.
   */
  public function testMessageNoGraph(): void {
    $this->config('graph.settings')->set('default-graph', NULL)->save();
    $bus = $this->service(MessageBusInterface::class);
    try {
      $bus->dispatch(new SyncUrls());
      self::fail('The message did not fail.');
    }
    catch (\Throwable $e) {
      self::assertStringContainsString('There is no graph to read the URLs from.', $e->getMessage());
    }
  }

  /**
   * Tests the status report entry.
   */
  public function testRequirements(): void {
    $requirements = $this->service(ReachabilityRequirements::class);
    $entry = $requirements->runtime()['reachability'];
    self::assertSame(RequirementSeverity::Warning, $entry['severity']);
    self::assertSame('0 URLs of other sites', self::text($entry['value']));
    self::assertSame('The URLs of the <em class="placeholder">Site</em> graph were never synced.', self::text($entry['description']));

    $this->addRemote('https://example.com/foo');
    $this->sync();
    $entry = $requirements->runtime()['reachability'];
    self::assertSame(RequirementSeverity::OK, $entry['severity']);
    self::assertSame('1 URL of other sites', self::text($entry['value']));
    self::assertStringStartsWith('The URLs of the <em class="placeholder">Site</em> graph were last synced ', self::text($entry['description']));

    $this->config('graph.settings')->set('default-graph', NULL)->save();
    $entry = $requirements->runtime()['reachability'];
    self::assertSame(RequirementSeverity::Warning, $entry['severity']);
    self::assertSame('No graph', self::text($entry['value']));
  }

  /**
   * Tests the reachability:sync command.
   */
  public function testCommand(): void {
    $this->addRemote('https://example.com/foo');
    $tester = new CommandTester($this->service(ReachabilitySyncCommand::class));
    $status = $tester->execute([]);
    self::assertSame(Command::SUCCESS, $status);
    self::assertStringContainsString('Synced the URLs of the site graph: 1 added, 0 removed, 0 with other origins, 1 in all.', self::display($tester));

    $other = $this->holdLock();
    $status = $tester->execute([]);
    self::assertSame(Command::FAILURE, $status);
    self::assertStringContainsString('Another sync is running.', self::display($tester));
    $other->release(UrlSync::LOCK);

    $this->config('graph.settings')->set('default-graph', NULL)->save();
    $status = $tester->execute([]);
    self::assertSame(Command::FAILURE, $status);
    self::assertStringContainsString('There is no graph to read the URLs from.', self::display($tester));
  }

  /**
   * Tests the reachability:reset command.
   *
   * Without --urls, the fetches, the fetch state and the schedule checkpoint are cleared, and each URL is due now. With
   * --urls, the URLs, the origins and the time of the last sync are removed too. A reset fails while a sync runs.
   */
  public function testResetCommand(): void {
    $this->addRemote('https://example.com/foo', ['drupal:node:1']);
    $this->addRemote('https://docs.example.org/bar', ['drupal:node:2']);
    $this->sync();
    $database = $this->container->get('database');
    \assert($database instanceof Connection);
    $hash = TrackedUrl::hash('https://example.com/foo');
    $database->update(Fetches::STATE_TABLE)->fields(['started' => 5000, 'claimed' => 4000, 'last_fetched' => 3000, 'last_status' => 200])->execute();
    $database->update(FetchHosts::TABLE)->fields(['free' => 5000, 'first_started' => 5000])->execute();
    $database->insert(Fetches::TABLE)->fields(['url_hash' => $hash, 'kind' => 'link', 'fetched' => 3000, 'status' => 200])->execute();
    $checkpoint = $this->container->get('keyvalue')->get(CheckpointState::COLLECTION);
    $checkpoint->set('scheduler_checkpoint_reachability', 'checkpoint');

    $tester = new CommandTester($this->service(ReachabilityResetCommand::class));
    $tester->setInputs(['no']);
    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('Nothing was reset.', self::display($tester));
    self::assertSame(1, $this->rowCount(Fetches::TABLE));

    self::assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => FALSE]));
    self::assertStringContainsString('Removed the fetches and the fetch state. 2 fetches are due now.', self::display($tester));
    self::assertSame(0, $this->rowCount(Fetches::TABLE));
    $states = $database->select(Fetches::STATE_TABLE, 's')->fields('s', ['started', 'claimed', 'last_fetched', 'last_status'])->execute()?->fetchAll(FetchAs::List);
    self::assertSame(\array_fill(0, 2, ['0', '0', NULL, NULL]), self::listRows($states ?? []));
    $hosts = $database->select(FetchHosts::TABLE, 'h')->fields('h', ['host', 'free', 'first_started'])->orderBy('host')->execute()?->fetchAll(FetchAs::List);
    self::assertSame([['docs.example.org', '0', '0'], ['example.com', '0', '0']], self::listRows($hosts ?? []));
    self::assertSame([], $checkpoint->getAll());
    self::assertCount(2, $this->rows());

    $other = $this->holdLock();
    self::assertSame(Command::FAILURE, $tester->execute(['--urls' => TRUE], ['interactive' => FALSE]));
    self::assertStringContainsString('A sync is running.', self::display($tester));
    self::assertCount(2, $this->rows());
    $other->release(UrlSync::LOCK);

    self::assertSame(Command::SUCCESS, $tester->execute(['--urls' => TRUE], ['interactive' => FALSE]));
    self::assertStringContainsString('Removed the fetches, the fetch state and the URLs.', self::display($tester));
    self::assertSame([], $this->rows());
    self::assertSame([], $this->origins());
    foreach ([Fetches::STATE_TABLE, FetchHosts::TABLE] as $table) {
      self::assertSame(0, $this->rowCount($table));
    }
    self::assertNull($this->service(SyncState::class)->lastSync());

    // The next sync adds the URLs again, each due now.
    self::assertSame(2, $this->sync()->added);
    self::assertSame(2, $this->rowCount(Fetches::STATE_TABLE, ['started' => 0]));
  }

  /**
   * Counts the rows of a table.
   *
   * @param string $table
   *   The table.
   * @param array<string, int|string> $conditions
   *   The value of each column the rows must have.
   */
  private function rowCount(string $table, array $conditions = []): int {
    $query = $this->service(Connection::class)->select($table, 't');
    foreach ($conditions as $column => $value) {
      $query->condition($column, $value);
    }
    $count = $query->countQuery()->execute()?->fetchField();

    return \is_numeric($count) ? (int) $count : -1;
  }

  /**
   * Gets rows with each value as a string, or NULL.
   *
   * @param array<mixed> $rows
   *   The rows, each a list of values.
   *
   * @return list<list<string|null>>
   *   The rows.
   */
  private static function listRows(array $rows): array {
    $list = [];
    foreach ($rows as $row) {
      self::assertIsArray($row);
      $list[] = \array_values(\array_map(static fn(mixed $value): ?string => \is_scalar($value) ? (string) $value : NULL, $row));
    }

    return $list;
  }

  /**
   * Gets the output of a command, with each run of whitespace as one space, as the output is wrapped.
   */
  private static function display(CommandTester $tester): string {
    return \implode(' ', preg_split('/\s+/', $tester->getDisplay(), flags: \PREG_SPLIT_NO_EMPTY));
  }

  /**
   * Gets a service by class.
   *
   * @template T of object
   *
   * @phpstan-param class-string<T> $class
   *
   * @phpstan-return T
   */
  private function service(string $class): object {
    $service = $this->container->get($class);
    self::assertInstanceOf($class, $service);

    return $service;
  }

  /**
   * Gets the text of a status report value or description.
   */
  private static function text(mixed $markup): string {
    self::assertInstanceOf(\Stringable::class, $markup);

    return (string) $markup;
  }

  /**
   * Holds the sync lock, as a sync in another process does.
   *
   * The `lock` service grants a lock again to the request that holds the lock, so the lock is held by another backend.
   */
  private function holdLock(): DatabaseLockBackend {
    $other = new DatabaseLockBackend($this->container->get('database'));
    self::assertTrue($other->acquire(UrlSync::LOCK));

    return $other;
  }

  /**
   * Adds the remote node of a link to the graph, as the entity source does.
   *
   * @param string $link
   *   The link, as written.
   * @param list<string> $origins
   *   The origins of the node, such as the entity that links to the URL.
   */
  private function addRemote(string $link, array $origins = []): RemoteNode {
    $resource = (new RemoteUrls())->resource($link);
    self::assertNotNull($resource);
    $node = RemoteNode::of($resource);
    $props = $node->props()->toArray();
    if ($origins !== []) {
      $props[Origins::PROP] = $origins;
    }
    $this->store->upsertNode($node->id(), NodeProps::of($props));
    $this->linkTo($node->id(), $origins);

    return $node;
  }

  /**
   * Adds a remote node of a link, with an edge from the origin that has the revision states in $states.
   *
   * @param string $link
   *   The link, as written.
   * @param string $origin
   *   The origin of the node, such as the entity that links to the URL.
   * @param array<string, bool> $states
   *   The `past`, `current` and `future` props of the edge.
   * @param string $relation
   *   The relation of the edge.
   */
  private function addRevisionRemote(string $link, string $origin, array $states, string $relation = 'link'): RemoteNode {
    $resource = (new RemoteUrls())->resource($link);
    self::assertNotNull($resource);
    $node = RemoteNode::of($resource);
    $this->store->upsertNode($node->id(), NodeProps::of([...$node->props()->toArray(), Origins::PROP => [$origin]]));
    $this->store->upsertNode(NodeId::of($origin), NodeProps::of(['type' => 'test']));
    $this->store->connect(NodeId::of($origin), $node->id(), EdgeProps::of(['relation' => $relation] + $states));

    return $node;
  }

  /**
   * Gets the id of the remote node of a link.
   */
  private function remoteId(string $link): string {
    $resource = (new RemoteUrls())->resource($link);
    self::assertNotNull($resource);

    return RemoteNode::of($resource)->id()->value;
  }

  /**
   * Gets the revision states of each URL.
   *
   * @return array<string, list<string>>
   *   The states of each URL, keyed by URL, in URL order.
   */
  private function revisions(): array {
    $revisions = [];
    foreach ($this->service(Connection::class)->select(TrackedUrls::TABLE, 'u')->fields('u', ['url', 'revisions'])->orderBy('url')->execute() ?? [] as $row) {
      $revisions[(string) $row->url] = Bridge\Revision\RevisionStates::fromBits((int) $row->revisions)->values();
    }

    return $revisions;
  }

  /**
   * Links to a remote node from each origin, or from another node when there is no origin.
   *
   * A URL with no edge that links to the URL or embeds the URL has no use, and the sync skips the URL.
   *
   * @param \Dpi\Graph\Id\NodeId $remote
   *   The remote node.
   * @param list<string> $origins
   *   The origins of the remote node.
   */
  private function linkTo(NodeId $remote, array $origins = []): void {
    foreach ($origins === [] ? ['test:linker'] : $origins as $from) {
      $this->store->upsertNode(NodeId::of($from), NodeProps::of(['type' => 'test']));
      $this->store->connect(NodeId::of($from), $remote, EdgeProps::of(['relation' => 'link']));
    }
  }

  /**
   * Gets the rows of the origin table.
   *
   * @return array<string, list<string>>
   *   The origins of each URL, in byte order, keyed by URL, in URL order.
   */
  private function origins(): array {
    $origins = [];
    $query = $this->service(Connection::class)->select(TrackedUrls::ORIGIN_TABLE, 'o')->fields('o', ['origin']);
    $query->innerJoin(TrackedUrls::TABLE, 'u', '[u].[url_hash] = [o].[url_hash]');
    $query->addField('u', 'url');
    foreach ($query->orderBy('u.url')->orderBy('o.origin')->execute() ?? [] as $row) {
      $row = (array) $row;
      $origins[(string) $row['url']][] = (string) $row['origin'];
    }

    return $origins;
  }

  /**
   * Asserts that the origin fingerprint of each URL is the fingerprint of the URL's origin rows.
   */
  private function assertFingerprints(): void {
    $origins = $this->origins();
    $revisions = [];
    $uses = [];
    foreach ($this->service(Connection::class)->select(TrackedUrls::ORIGIN_TABLE, 'o')->fields('o', ['url_hash', 'origin', 'link', 'media', 'revisions'])->execute() ?? [] as $row) {
      $revisions[(string) $row->url_hash][(string) $row->origin] = (int) $row->revisions;
      // A link origin is not listed (TrackedUrl::$originUses).
      $use = match (TRUE) {
        (bool) $row->link && (bool) $row->media => TrackedUrl::LINK | TrackedUrl::MEDIA,
        (bool) $row->media => TrackedUrl::MEDIA,
        default => TrackedUrl::LINK,
      };
      if ($use !== TrackedUrl::LINK) {
        $uses[(string) $row->url_hash][(string) $row->origin] = $use;
      }
    }
    foreach ($this->service(Connection::class)->select(TrackedUrls::TABLE, 'u')->fields('u', ['url', 'url_hash', 'origins_hash', 'link', 'media', 'revisions'])->execute() ?? [] as $row) {
      $row = (array) $row;
      $originRevisions = $revisions[(string) $row['url_hash']] ?? [];
      \ksort($originRevisions, \SORT_STRING);
      $originUses = $uses[(string) $row['url_hash']] ?? [];
      \ksort($originUses, \SORT_STRING);
      self::assertSame(TrackedUrl::fingerprint($origins[(string) $row['url']] ?? [], (bool) $row['link'], (bool) $row['media'], $originUses, (int) $row['revisions'], $originRevisions), $row['origins_hash'], (string) $row['url']);
    }
  }

  private function sync(): UrlSyncResult {
    $result = $this->service(UrlSync::class)->sync();
    self::assertNotNull($result);

    return $result;
  }

  /**
   * Gets the rows of the URL table.
   *
   * @return array<string, array{string, string}>
   *   The host and provider of each URL, keyed by URL, in URL order.
   */
  private function rows(): array {
    $rows = [];
    foreach ($this->container->get('database')->select(TrackedUrls::TABLE, 'u')->fields('u')->orderBy('url')->execute() ?? [] as $row) {
      $row = (array) $row;
      self::assertSame(TrackedUrl::hash((string) $row['url']), $row['url_hash']);
      $rows[(string) $row['url']] = [(string) $row['host'], (string) $row['provider']];
    }

    return $rows;
  }

}
