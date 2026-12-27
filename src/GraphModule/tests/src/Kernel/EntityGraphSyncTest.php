<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Dpi\Graph\Traversal;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Hook\GraphSyncHooks;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Sync\EntityGraphSyncQueue;
use Drupal\graph\Sync\Event\GraphSyncedEvent;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\graph\Sync\LiveGraphs;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that saving and deleting entities updates only the live graphs.
 *
 * A live graph is a graph set to be kept up to date as content is saved. The `site` graph is in the default
 * connection, the Drupal database (drupal://default), so the graph is written once the transaction of each save
 * commits.
 */
#[CoversClass(Bridge\Sync\EntityGraphSync::class)]
#[CoversClass(EntityGraphSyncQueue::class)]
#[CoversClass(GraphSyncedEvent::class)]
#[CoversClass(GraphSyncHooks::class)]
#[CoversClass(LiveGraphs::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityGraphSyncTest extends KernelTestBase {

  use EntityReferenceFieldCreationTrait;
  use GraphStoreTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'graph',
  ];

  /**
   * The graph of the default connection.
   */
  private AdapterGraphStore $default;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Read by GraphServiceProvider::process(), which runs after this.
    $container->setParameter('graph.default', 'drupal');
    // A second connection, next to the Drupal database, that needs no server.
    $container->setParameter('graph.connections', ['sqlite' => 'sqlite:///:memory:']);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->createEntityReferenceField('entity_test', 'entity_test', 'field_related', 'Related', 'entity_test');

    $default = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $default);
    $this->default = $default;
    $this->default->ensureSchema();
    $this->letVisitorsView();

    $site = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'updates' => GraphUpdates::Live->value]);
    $site->setSources(['drupal-entities'])->save();
    // The graph enables the features enabled by default, in the rebuilt container.
    $this->container->get('kernel')->rebuildContainer();
  }

  protected function tearDown(): void {
    $this->default->drop();
    $this->store?->drop();
    parent::tearDown();
  }

  /**
   * Tests that saves leave a seeded graph alone.
   *
   * With no graph kept up to date as content is saved, nothing is written.
   */
  public function testSeededOnly(): void {
    Graph::load('site')?->set('updates', GraphUpdates::Seed->value)->save();
    self::assertFalse($this->container->get(LiveGraphs::class)->any());

    $entity = $this->entity('Unsynced');
    self::assertNull($this->default->loadNode(self::nodeId($entity)));
  }

  /**
   * Tests that each live graph is synced, in the graph namespace.
   */
  public function testLive(): void {
    $namespace = 'sync_' . $this->databasePrefix;
    $preview = Graph::create(['id' => 'preview', 'label' => 'Preview', 'connection' => 'drupal', 'namespace' => $namespace, 'updates' => GraphUpdates::Live->value]);
    $preview->setSources(['drupal-entities'])->save();
    $store = $this->store('drupal', $namespace);
    $store->ensureSchema();

    $entity = $this->entity('Synced');
    self::assertSame('Synced', $this->default->loadNode(self::nodeId($entity))?->props->get('label'));
    self::assertSame('Synced', $store->loadNode(self::nodeId($entity))?->props->get('label'));
  }

  /**
   * Tests that an event with the applied plans is dispatched for each live graph that was synced.
   *
   * A listener that fails does not stop the save.
   */
  public function testSyncedEvent(): void {
    $events = [];
    $dispatcher = $this->container->get('event_dispatcher');
    $dispatcher->addListener(GraphSyncedEvent::class, static function (GraphSyncedEvent $event) use (&$events): void {
      $events[] = $event;
      throw new \RuntimeException('The listener failed.');
    });

    $target = $this->entity('Target');
    self::assertCount(1, $events);
    self::assertSame('site', $events[0]->graph->id());
    self::assertFalse($events[0]->isEmpty());
    self::assertSame([self::nodeId($target)], \array_map(static fn(Sync\Plan $plan): Id\NodeId => $plan->origin, $events[0]->plans));
    self::assertContains(self::nodeId($target), $events[0]->nodes());
    self::assertContains($this->url($target), $events[0]->nodes(), 'A node that the plan created');

    // The nodes of an edge that the plan created.
    $source = $this->entity('Source', $target);
    self::assertCount(2, $events);
    self::assertContains(self::nodeId($source), $events[1]->nodes());
    self::assertContains(self::nodeId($target), $events[1]->nodes());

    // A save that changes nothing in the graph.
    $target->save();
    self::assertCount(3, $events);
    self::assertTrue($events[2]->isEmpty());
    self::assertSame([], $events[2]->nodes());
  }

  /**
   * Tests that a graph that disables a feature is synced without the nodes the feature finds.
   *
   * The namespace dispatcher is used. The other graphs still have the feature.
   */
  public function testDisabledFeature(): void {
    $namespace = 'sync_' . $this->databasePrefix;
    $preview = Graph::create(['id' => 'preview', 'label' => 'Preview', 'connection' => 'drupal', 'namespace' => $namespace, 'updates' => GraphUpdates::Live->value]);
    $preview->setSources(['drupal-entities'])->setListeners(\array_values(\array_diff(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), [Bridge\Source\EventListener\ReferenceFieldListener::ID])))->save();
    $this->container->get('kernel')->rebuildContainer();
    $store = $this->store('drupal', $namespace);
    $store->ensureSchema();

    $target = $this->entity('Target');
    $source = $this->entity('Source', $target);

    self::assertSame('field_related', $this->edge(self::nodeId($source), self::nodeId($target))['field'] ?? NULL);
    self::assertSame('Source', $store->loadNode(self::nodeId($source))?->props->get('label'));
    self::assertNotContains(self::nodeId($target), \array_map(static fn (Edge\Edge $edge): Id\NodeId => $edge->to->id(), $store->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: self::nodeId($source),
    ))->ids()));
  }

  /**
   * A created entity is in the graph with the edges.
   */
  public function testCreate(): void {
    $target = $this->entity('Target');
    $source = $this->entity('Source', $target);

    $node = $this->default->loadNode(self::nodeId($source));
    self::assertSame('Source', $node?->props->get('label'));
    self::assertSame(Id\NodeId::list([self::nodeId($source)]), Sync\Origins::of($node->props));

    $related = $this->edge(self::nodeId($source), self::nodeId($target));
    self::assertSame('field_related', $related['field'] ?? NULL);
    self::assertSame(Id\NodeId::list([self::nodeId($source)]), Sync\Origins::of($related));

    // The URL of the entity page, also derived from the entity, leads to the entity.
    $url = $this->url($source);
    self::assertSame(Id\NodeId::list([self::nodeId($source)]), Sync\Origins::of($this->default->loadNode($url)->props ?? []));
    self::assertNotNull($this->edge($url, self::nodeId($source)));
  }

  /**
   * A changed reference moves the edge.
   */
  public function testChangedReference(): void {
    $first = $this->entity('First');
    $second = $this->entity('Second');
    $source = $this->entity('Source', $first);

    $source->set('field_related', $second);
    $source->set('name', 'Source, renamed');
    $source->save();

    self::assertNull($this->edge(self::nodeId($source), self::nodeId($first)));
    self::assertNotNull($this->edge(self::nodeId($source), self::nodeId($second)));
    self::assertSame('Source, renamed', $this->default->loadNode(self::nodeId($source))?->props->get('label'));
  }

  /**
   * A deleted entity is removed with the nodes the entity led to.
   */
  public function testDelete(): void {
    $target = $this->entity('Target');
    $source = $this->entity('Source', $target);
    $url = $this->url($source);

    $source->delete();

    self::assertNull($this->default->loadNode(self::nodeId($source)));
    self::assertNull($this->default->loadNode($url));
    self::assertNotNull($this->default->loadNode(self::nodeId($target)));
    // Only the URL of the target page leads into the target.
    self::assertSame([$this->url($target)], \array_map(static fn (Edge\Edge $edge): Id\NodeId => $edge->from->id(), $this->default->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: self::nodeId($target),
      direction: Traversal\Direction::In,
    ))->ids()));
  }

  /**
   * Tests that a save reaches only the live graph of two graphs with the same sources.
   *
   * The two graphs have the four site sources, are in two connections, and are kept up to date differently. A save
   * reaches only the graph kept up to date as content is saved, whichever graph that is.
   */
  public function testSameSources(): void {
    $site = Graph::load('site');
    self::assertInstanceOf(Graph::class, $site);
    $site->setSources($this->container->get(GraphSources::class)->own())->save();
    $copy = Graph::create(['id' => 'copy', 'label' => 'Copy', 'connection' => 'sqlite', 'updates' => GraphUpdates::Seed->value]);
    $copy->setSources($this->container->get(GraphSources::class)->own())->save();
    $sqlite = new AdapterGraphStore($this->adapters()->get('sqlite'));
    $sqlite->ensureSchema();

    $first = $this->entity('First');
    self::assertSame('First', $this->default->loadNode(self::nodeId($first))?->props->get('label'));
    self::assertNull($sqlite->loadNode(self::nodeId($first)), 'Only seeded');
    self::assertSame(0, \iterator_count($sqlite->nodes()), 'Nothing at all');

    // The other way round.
    $site->set('updates', GraphUpdates::Seed->value)->save();
    $copy->set('updates', GraphUpdates::Live->value)->save();
    $second = $this->entity('Second');
    self::assertNull($this->default->loadNode(self::nodeId($second)), 'Only seeded');
    self::assertSame('Second', $sqlite->loadNode(self::nodeId($second))?->props->get('label'));
    self::assertNull($sqlite->loadNode(self::nodeId($first)), 'Saved before the graph was kept up to date');
  }

  /**
   * Tests that the manifest of each origin is the same as after a seed, so a seeded graph needs no change.
   */
  public function testNoChange(): void {
    $target = $this->entity('Target');
    $source = $this->entity('Source', $target);
    $this->default->reset();
    $sources = \array_map(fn (string $source): Sync\ManifestSourceInterface => $source === Bridge\Source\EntityGraphSource::class ? $this->container->get($source)->withEntityTypes(['entity_test']) : $this->container->get($source), GraphSources::OWN);
    foreach ($sources as $site) {
      Source\GraphSourceLoader::load($site, $this->default);
    }

    $sync = $this->container->get(Bridge\Sync\EntityGraphSync::class);
    foreach ([$target, $source] as $entity) {
      $plan = $sync->plan($this->default, Bridge\Entity\EntityId::of('entity_test', (string) $entity->id()));
      self::assertTrue($plan->isEmpty(), \sprintf('%s: %d changes', $entity->label(), \count($plan)));
    }
    // The manifests of every origin, of every source, not only the entities. The graph is made of the manifests.
    $origins = 0;
    foreach ($sources as $site) {
      foreach ($site->manifests() as $manifest) {
        $plan = Sync\Plan::between(Sync\Snapshot::read($this->default, $manifest), $manifest, $site->propsMerge());
        self::assertTrue($plan->isEmpty(), \sprintf('%s: %d changes', $manifest->origin, \count($plan)));
        $origins++;
      }
    }
    self::assertGreaterThan(2, $origins, 'The entities, and the front page');

    // Syncing after a reset adds back the seeded nodes and edges.
    $this->default->reset();
    $plan = $sync->sync($this->default, Bridge\Entity\EntityId::of('entity_test', (string) $source->id()));
    self::assertSame([], $plan->nodes(Sync\ChangeType::Update));
    self::assertNotCount(0, $plan->skipped(), 'The reference to the target, which the graph no longer has');
  }

  /**
   * Creates and saves an entity_test, which references another entity_test.
   */
  private function entity(string $name, ?EntityTest $related = NULL): EntityTest {
    $entity = EntityTest::create(['name' => $name, 'field_related' => $related]);
    $entity->save();
    return $entity;
  }

  /**
   * Gets the node id of the entity page on the first base URL.
   */
  private function url(EntityTest $entity): Id\NodeId {
    $path = Bridge\Url\CanonicalPath::of($entity);
    self::assertNotNull($path);
    $urls = $this->container->get(Bridge\Url\SiteUrls::class)->urls($path);
    self::assertNotSame([], $urls);
    return $urls[0]->node()->id();
  }

  /**
   * Gets the edge props in the default graph, or NULL.
   *
   * @return array<string, mixed>|null
   *   The edge props.
   */
  private function edge(Id\NodeId $from, Id\NodeId $to): ?array {
    foreach ($this->default->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: $from,
    )) as $edge => $props) {
      if ($edge->to->id() === $to) {
        return $props->toArray();
      }
    }
    return NULL;
  }

}
