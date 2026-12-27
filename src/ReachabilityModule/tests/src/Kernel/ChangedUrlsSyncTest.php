<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal\Node\VerbatimLinkNode;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Props\EdgeProps;
use Dpi\Graph\Props\NodeProps;
use Dpi\Graph\Source\Remote\RemoteNode;
use Dpi\Graph\Source\Remote\RemoteUrls;
use Dpi\Graph\Sync\Origins;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Command\GraphSeedCommand;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\Event\GraphSeededEvent;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\reachability\EventSubscriber\GraphChangesSubscriber;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrls;
use Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrlsHandler;
use Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrls;
use Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrlsHandler;
use Drupal\reachability\Sync\SyncRequest;
use Drupal\reachability\Sync\SyncState;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Tests that the URL table follows the checked graph after content changes and after a seed.
 *
 * The `site` graph is kept up to date as content is saved. A page has a link field with any number of links.
 */
#[Attributes\CoversClass(GraphChangesSubscriber::class)]
#[Attributes\CoversClass(SyncChangedUrlsHandler::class)]
#[Attributes\CoversClass(SyncRequestedUrlsHandler::class)]
#[Attributes\CoversClass(SyncRequest::class)]
#[Attributes\CoversClass(UrlSync::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class ChangedUrlsSyncTest extends KernelTestBase {

  use GraphStoreTrait;

  private const A = 'https://example.com/a';

  private const B = 'https://example.com/b';

  protected static $modules = [
    'system',
    'user',
    'field',
    'link',
    'node',
    'text',
    'filter',
    'pinto',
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
    $this->installConfig(['field', 'system', 'node', 'filter', 'graph', 'reachability']);

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'field_link', 'entity_type' => 'node', 'type' => 'link', 'cardinality' => -1])->save();
    FieldConfig::create(['field_name' => 'field_link', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Link'])->save();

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
   * Tests that the URLs of a page are synced when the page is created, changed and deleted.
   *
   * Two pages link to one URL. The URL stays until the second page is deleted.
   */
  public function testSave(): void {
    $first = $this->page(self::A);
    $firstOrigin = 'drupal:entity:node:' . $first->id();
    self::assertSame([self::A => [$firstOrigin]], $this->origins());
    // The new URL is due for a fetch.
    self::assertSame(1, $this->rowCount(Fetches::STATE_TABLE));
    // Only a sync of every URL records the time of the last sync.
    self::assertNull($this->service(SyncState::class)->lastSync());
    self::assertNull($this->service(SyncRequest::class)->requestedAt());

    // The page links to another URL.
    $first->set('field_link', ['uri' => self::B])->save();
    self::assertSame([self::B => [$firstOrigin]], $this->origins());
    self::assertSame(1, $this->rowCount(Fetches::STATE_TABLE));

    // A second page links to the same URL.
    $second = $this->page(self::B);
    $secondOrigin = 'drupal:entity:node:' . $second->id();
    self::assertSame([self::B => [$firstOrigin, $secondOrigin]], $this->origins());

    // A save that changes no link keeps the URLs.
    $second->setTitle('Renamed')->save();
    self::assertSame([self::B => [$firstOrigin, $secondOrigin]], $this->origins());

    $first->delete();
    self::assertSame([self::B => [$secondOrigin]], $this->origins());
    $second->delete();
    self::assertSame([], $this->origins());
    self::assertSame(0, $this->rowCount(TrackedUrls::TABLE));
    self::assertSame(0, $this->rowCount(Fetches::STATE_TABLE));

    // A sync of every URL finds nothing to change.
    $result = $this->service(UrlSync::class)->sync();
    self::assertSame([0, 0, 0], [$result?->added, $result?->removed, $result?->changed]);
  }

  /**
   * Tests that the URL table matches a sync of every URL after pages are saved.
   */
  public function testMatchesFullSync(): void {
    $this->page(self::A);
    $page = $this->page(self::B);
    $page->set('field_link', [['uri' => self::A], ['uri' => 'https://example.org/c']])->save();
    $before = $this->origins();
    self::assertSame([self::A, 'https://example.org/c'], \array_keys($before));

    $result = $this->service(UrlSync::class)->sync();
    self::assertSame([0, 0, 0, 2], [$result?->added, $result?->removed, $result?->changed, $result?->unchanged]);
    self::assertSame($before, $this->origins());
  }

  /**
   * Tests that the URLs of changed content are not synced when the setting is disabled.
   */
  public function testDisabled(): void {
    $this->config('reachability.settings')->set('sync-after-changes', FALSE)->save();
    $this->page(self::A);
    self::assertSame([], $this->origins());
    self::assertNull($this->service(SyncRequest::class)->requestedAt());
  }

  /**
   * Tests that a change of a graph that is not the checked graph is skipped.
   */
  public function testOtherGraph(): void {
    Graph::create(['id' => 'other', 'label' => 'Other', 'connection' => 'drupal', 'namespace' => 'other_' . $this->databasePrefix])->save();
    $this->config('reachability.settings')->set('graph', 'other')->save();
    $this->page(self::A);
    self::assertSame(0, $this->rowCount(TrackedUrls::TABLE));

    $site = Graph::load('site');
    self::assertInstanceOf(Graph::class, $site);
    $this->service(EventDispatcherInterface::class)->dispatch(new GraphSeededEvent(graph: $site, reset: TRUE, succeeded: TRUE));
    self::assertNull($this->service(SyncRequest::class)->requestedAt());

    // A message that was sent before the checked graph changed is skipped.
    $this->service(MessageBusInterface::class)->dispatch(new SyncChangedUrls(graph: 'site', nodes: []));
    self::assertNull($this->service(SyncRequest::class)->requestedAt());
  }

  /**
   * Tests that a sync of every URL is requested when the URLs of a page cannot be synced during another sync.
   */
  public function testLocked(): void {
    $other = new DatabaseLockBackend($this->service(Connection::class));
    self::assertTrue($other->acquire(UrlSync::LOCK));
    $this->page(self::A);
    self::assertSame([], $this->origins());
    $request = $this->service(SyncRequest::class);
    self::assertNotNull($request->requestedAt());

    // The requested sync waits while the other sync runs.
    $this->service(MessageBusInterface::class)->dispatch(new SyncRequestedUrls());
    self::assertNotNull($request->requestedAt());

    $other->release(UrlSync::LOCK);
    $this->service(MessageBusInterface::class)->dispatch(new SyncRequestedUrls());
    self::assertNull($request->requestedAt());
    self::assertSame([self::A], \array_keys($this->origins()));
  }

  /**
   * Tests that a sync of every URL is requested after a seed of the checked graph that succeeded.
   */
  public function testSeeded(): void {
    $this->config('reachability.settings')->set('sync-after-changes', FALSE)->save();
    $this->page(self::A);
    $request = $this->service(SyncRequest::class);
    $site = Graph::load('site');
    self::assertInstanceOf(Graph::class, $site);
    $dispatcher = $this->service(EventDispatcherInterface::class);

    $dispatcher->dispatch(new GraphSeededEvent(graph: $site, reset: TRUE, succeeded: FALSE));
    self::assertNull($request->requestedAt(), 'A failed seed');

    $this->config('reachability.settings')->set('sync-after-seed', FALSE)->save();
    $dispatcher->dispatch(new GraphSeededEvent(graph: $site, reset: TRUE, succeeded: TRUE));
    self::assertNull($request->requestedAt(), 'The setting is disabled');
    $this->config('reachability.settings')->set('sync-after-seed', TRUE)->save();

    // The seed command dispatches the event.
    $command = $this->container->get(GraphSeedCommand::class);
    self::assertInstanceOf(GraphSeedCommand::class, $command);
    $tester = new CommandTester($command);
    self::assertSame(Command::SUCCESS, $tester->execute(['graph' => 'site'], ['decorated' => FALSE]), $tester->getDisplay());
    self::assertNotNull($request->requestedAt());
    self::assertSame([], $this->origins());

    $this->service(MessageBusInterface::class)->dispatch(new SyncRequestedUrls());
    self::assertNull($request->requestedAt());
    self::assertSame([self::A], \array_keys($this->origins()));
    self::assertNotNull($this->service(SyncState::class)->lastSync());
  }

  /**
   * Tests that a request made during a sync keeps waiting after the sync.
   */
  public function testRequest(): void {
    $request = $this->service(SyncRequest::class);
    self::assertNull($request->token());
    self::assertNull($request->requestedAt());

    $request->request();
    $first = $request->token();
    self::assertNotNull($first);
    $request->request();
    self::assertNotSame($first, $request->token());
    $request->fulfil($first);
    self::assertNotNull($request->requestedAt());

    // Any sync of every URL removes the request that waited when the sync started.
    self::assertNotNull($this->service(UrlSync::class)->sync());
    self::assertNull($request->requestedAt());
  }

  /**
   * Tests that a requested sync without a graph fails without a retry, and removes the request.
   */
  public function testRequestedNoGraph(): void {
    $this->config('graph.settings')->set('default-graph', NULL)->save();
    $request = $this->service(SyncRequest::class);
    $request->request();
    try {
      $this->service(MessageBusInterface::class)->dispatch(new SyncRequestedUrls());
      self::fail('The message did not fail.');
    }
    catch (\Throwable $e) {
      self::assertStringContainsString('There is no graph to read the URLs from.', $e->getMessage());
    }
    self::assertNull($request->requestedAt());
  }

  /**
   * Tests that the URL of a media item is synced when the content that uses the media item changes.
   *
   * The URL of a media item gets the revision states of the edges into the media item. A past revision of a page uses
   * the media item, so the URL is not tracked. Then the current revision of the page uses the media item.
   */
  public function testMediaItem(): void {
    $media = NodeId::of('drupal:entity:media:5');
    $page = NodeId::of('drupal:entity:node:90');
    $remote = $this->remote('https://vimeo.com/76979871', $media, 'remote-media');
    $this->default->upsertNode($page, NodeProps::of(['type' => 'test']));
    $this->default->connect($page, $media, EdgeProps::of(['relation' => 'reference', 'past' => TRUE, 'current' => FALSE]));
    self::assertSame(0, $this->service(UrlSync::class)->sync()?->added);

    $this->default->disconnect($page, $media);
    $this->default->connect($page, $media, EdgeProps::of(['relation' => 'reference', 'current' => TRUE]));
    // The plan of the page has the edge to the media item, not the remote node.
    $result = $this->service(UrlSync::class)->syncNodes([$page, $media]);
    self::assertSame(1, $result?->added);
    self::assertSame(['https://vimeo.com/76979871' => [$media->value]], $this->origins());

    // The page no longer uses the media item in a recorded state.
    $this->default->disconnect($page, $media);
    $this->default->connect($page, $media, EdgeProps::of(['relation' => 'reference', 'past' => TRUE, 'current' => FALSE]));
    self::assertSame(1, $this->service(UrlSync::class)->syncNodes([$page, $media])?->removed);
    self::assertSame([], $this->origins());
    self::assertNotNull($this->default->loadNode($remote));
  }

  /**
   * Tests that a URL is synced when only the edge to the link as written changes.
   *
   * A page writes a link differently from the URL. The page has an edge to the link as written, and the link as
   * written has an edge to the remote node.
   */
  public function testVerbatimLink(): void {
    $page = NodeId::of('drupal:entity:node:91');
    $verbatim = VerbatimLinkNode::for('http://Example.com/a/');
    $remote = $this->remote(self::A, $page, 'link', ['past' => TRUE, 'current' => FALSE]);
    $this->default->upsertNode($verbatim, NodeProps::of(['type' => VerbatimLinkNode::NODE_TYPE, 'link' => 'http://Example.com/a/']));
    $this->default->connect($verbatim, $remote, EdgeProps::of(['relation' => 'normalised']));
    $this->default->connect($page, $verbatim, EdgeProps::of(['relation' => 'link', 'current' => TRUE]));

    self::assertSame(1, $this->service(UrlSync::class)->syncNodes([$verbatim])?->added);
    self::assertSame([self::A => [$page->value]], $this->origins());
  }

  /**
   * Creates a page that links to a URL.
   */
  private function page(string $link): Node {
    $page = Node::create(['type' => 'page', 'title' => 'Page', 'field_link' => ['uri' => $link]]);
    $page->save();

    return $page;
  }

  /**
   * Adds a remote node of a link to the graph, with an origin and an edge from the origin.
   *
   * @phpstan-param array<string, bool> $states
   */
  private function remote(string $link, NodeId $origin, string $relation, array $states = ['current' => TRUE]): NodeId {
    $resource = (new RemoteUrls())->resource($link);
    self::assertNotNull($resource);
    $node = RemoteNode::of($resource);
    $this->default->upsertNode($node->id(), NodeProps::of([...$node->props()->toArray(), Origins::PROP => [$origin->value]]));
    $this->default->upsertNode($origin, NodeProps::of(['type' => 'test']));
    $this->default->connect($origin, $node->id(), EdgeProps::of(['relation' => $relation] + $states));

    return $node->id();
  }

  /**
   * Gets the origins of each tracked URL.
   *
   * @return array<string, list<string>>
   *   The origins in order, keyed by URL, in URL order.
   *
   * @phpstan-impure
   */
  private function origins(): array {
    $origins = [];
    $query = $this->service(Connection::class)->select(TrackedUrls::TABLE, 'u')->fields('u', ['url']);
    $query->leftJoin(TrackedUrls::ORIGIN_TABLE, 'o', '[o].[url_hash] = [u].[url_hash]');
    $query->addField('o', 'origin');
    foreach ($query->orderBy('u.url')->orderBy('o.origin')->execute() ?? [] as $row) {
      $row = (array) $row;
      $origins[(string) $row['url']][] = (string) $row['origin'];
    }

    return $origins;
  }

  /**
   * @phpstan-impure
   */
  private function rowCount(string $table): int {
    $count = $this->service(Connection::class)->select($table, 't')->countQuery()->execute()?->fetchField();

    return \is_numeric($count) ? (int) $count : 0;
  }

  /**
   * @template T of object
   *
   * @phpstan-param class-string<T> $class
   * @phpstan-return T
   */
  private function service(string $class): object {
    $service = $this->container->get($class);
    self::assertInstanceOf($class, $service);

    return $service;
  }

}
