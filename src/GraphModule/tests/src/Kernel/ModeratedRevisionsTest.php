<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestRevPub;
use Drupal\entity_test\EntityTestHelper;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests a moderated entity with a published revision and a draft on top.
 *
 * The graph is seeded with `graph:seed` into each kind of store, then queried. Live follows the reference of the
 * published revision, and preview follows the reference of the draft.
 *
 * The DSN of each connection is an environment variable (CONNECTIONS_ENV_VARS), set in phpunit.xml.dist. A connection
 * with an empty variable fails. Each test method seeds a separate graph namespace, named after the database prefix of
 * the test. So test processes running at the same time, and the default graphs of the servers, do not affect each
 * other. The namespace is dropped afterwards.
 */
#[CoversClass(Bridge\Command\DrupalGraphLoadCommand::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class ModeratedRevisionsTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use ContentModerationTestTrait;
  use EntityReferenceFieldCreationTrait;
  use GraphStoreTrait;

  /**
   * The connections to seed: name => the environment variable with the DSN.
   */
  private const CONNECTIONS_ENV_VARS = [
    'sql' => 'GRAPH_TEST_DATABASE_URL',
    'neo4j' => 'NEO4J_TEST_URL',
    'falkordb' => 'FALKORDB_TEST_URL',
    'ladybug' => 'LADYBUG_TEST_URL',
    'valkey' => 'VALKEY_TEST_URL',
    'youtrackdb' => 'YOUTRACKDB_TEST_URL',
  ];

  protected static $modules = [
    'system',
    'user',
    'field',
    'entity_test',
    'workflows',
    'content_moderation',
    'graph',
  ];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Read by GraphServiceProvider::alter(), which runs after this.
    $container->setParameter('graph.connections', self::connections());
  }

  /**
   * Gets the connections with a variable set.
   *
   * @return array<string, string>
   *   Connection name => DSN.
   */
  private static function connections(): array {
    return \array_filter(\array_map(\getenv(...), self::CONNECTIONS_ENV_VARS));
  }

  /**
   * @return iterable<string, array{string}>
   *   A connection name per store with a variable set.
   */
  public static function stores(): iterable {
    foreach (\array_keys(self::connections()) as $connection) {
      yield $connection => [$connection];
    }
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_revpub');
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['content_moderation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    EntityTestHelper::createBundle('page', 'Page', 'entity_test_revpub');
    $this->createEntityReferenceField('entity_test_revpub', 'page', 'field_related', 'Related', 'entity_test');
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'entity_test_revpub', 'page');
    $this->letVisitorsView();
  }

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  /**
   * The draft is only in preview.
   */
  #[DataProvider('stores')]
  public function testDraft(string $connection): void {
    $namespace = 'moderated_' . $this->databasePrefix;
    $store = $this->store($connection, $namespace);

    $live = EntityTest::create(['name' => 'Live target']);
    $live->save();
    $draft = EntityTest::create(['name' => 'Draft target']);
    $draft->save();

    $page = EntityTestRevPub::create([
      'type' => 'page',
      'name' => 'Launch',
      'field_related' => $live,
      'moderation_state' => 'published',
    ]);
    $page->save();
    $publishedRevisionId = $page->getRevisionId();

    // A draft of published content is a future revision, not the default revision.
    $page->set('name', 'Launch (draft)');
    $page->set('field_related', $draft);
    $page->set('moderation_state', 'draft');
    $page->save();
    self::assertFalse($page->isDefaultRevision());
    self::assertNotSame($publishedRevisionId, $page->getRevisionId());

    $tester = new CommandTester($this->container->get(Bridge\Command\DrupalGraphLoadCommand::class));
    self::assertSame(0, $tester->execute([
      'connection' => $connection,
      '--namespace' => $namespace,
      '--reset' => TRUE,
      '--entity-type' => ['entity_test', 'entity_test_revpub'],
    ], ['decorated' => FALSE]), $tester->getDisplay());

    // As strings, as the graph is compared as data.
    $node = self::nodeId($page)->value;
    $liveNode = self::nodeId($live)->value;
    $draftNode = self::nodeId($draft)->value;

    // The whole graph. The page is the published revision, flagged as having a draft. entity_test is neither
    // publishable nor revisionable.
    $nodes = [
      $liveNode => [
        'type' => 'entity_test',
        'kind' => 'entity',
        'entityType' => 'entity_test',
        'bundle' => 'entity_test',
        'entityId' => (string) $live->id(),
        'uuid' => $live->uuid(),
        'label' => 'Live target',
        'langcode' => 'en',
        'langcodes' => ['en'],
        'origins' => [$liveNode],
        'present' => TRUE,
      ],
      $draftNode => [
        'type' => 'entity_test',
        'kind' => 'entity',
        'entityType' => 'entity_test',
        'bundle' => 'entity_test',
        'entityId' => (string) $draft->id(),
        'uuid' => $draft->uuid(),
        'label' => 'Draft target',
        'langcode' => 'en',
        'langcodes' => ['en'],
        'origins' => [$draftNode],
        'present' => TRUE,
      ],
      $node => [
        'type' => 'entity_test_revpub',
        'kind' => 'entity',
        'entityType' => 'entity_test_revpub',
        'bundle' => 'page',
        'entityId' => (string) $page->id(),
        'uuid' => $page->uuid(),
        'label' => 'Launch',
        'langcode' => 'en',
        'langcodes' => ['en'],
        'published_en' => TRUE,
        // The seed records no past revisions, so the page has no `hasPast`.
        'hasCurrent' => TRUE,
        'hasFuture' => TRUE,
        'origins' => [$node],
        'present' => TRUE,
      ],
    ];
    // The page of each entity, at the single base URL of the site, which leads to the entity. The page is derived from
    // the entity, the same as the entity edges.
    $urlEdges = [];
    foreach ([$liveNode => $live, $draftNode => $draft, $node => $page] as $entityNode => $entity) {
      $url = 'http://localhost' . Bridge\Url\CanonicalPath::of($entity);
      $nodes[Bridge\Node\UrlNode::for($url)->value] = ['type' => 'url', 'kind' => Bridge\Node\EntityKind::Locator->value, 'bundle' => 'http://localhost/', 'base' => 'http://localhost/', 'url' => $url, 'urlType' => 'canonical', 'origins' => [$entityNode]];
      // The page has a draft, and the draft has the URL too, so the edge of the page is current and future.
      $states = $entity === $page ? 'current+future' : 'current';
      $urlEdges[] = [Bridge\Node\UrlNode::for($url)->value, $entityNode, ['relation' => 'canonical', 'langcode' => '*', 'current' => TRUE, ...$entity === $page ? ['future' => TRUE] : [], 'references' => ["canonical::*:$states"], 'origins' => [$entityNode]]];
    }
    // The front page, which the root leads to. With no front page set (the system module config is not installed), the
    // front page leads nowhere. Derived from the front page.
    $nodes[Bridge\Node\FrontNode::ID] = ['type' => 'front', 'kind' => Bridge\Node\EntityKind::Locator->value, 'label' => 'Front page', 'path' => '', 'origins' => [Bridge\Node\FrontNode::ID]];
    $nodes[Bridge\Node\UrlNode::for('http://localhost/')->value] = ['type' => 'url', 'kind' => Bridge\Node\EntityKind::Locator->value, 'bundle' => 'http://localhost/', 'base' => 'http://localhost/', 'url' => 'http://localhost/', 'origins' => [Bridge\Node\FrontNode::ID]];
    $urlEdges[] = [Bridge\Node\UrlNode::for('http://localhost/')->value, Bridge\Node\FrontNode::ID, ['relation' => 'front-page', 'langcode' => '*', 'current' => TRUE, 'references' => ['front-page::*:current'], 'origins' => [Bridge\Node\FrontNode::ID]]];
    self::assertEquals($nodes, Node\Nodes::of($store->nodes())->toArray());

    // The reference of the published revision is live, and the reference of the draft is preview. The targets
    // reference nothing.
    self::assertEquals(self::byPair([
      [$node, $liveNode, ['relation' => 'reference', 'field' => 'field_related', 'langcode' => '*', 'current' => TRUE, 'references' => ['reference:field_related:*:current'], 'origins' => [$node]]],
      [$node, $draftNode, ['relation' => 'reference', 'field' => 'field_related', 'langcode' => '*', 'current' => FALSE, 'future' => TRUE, 'references' => ['reference:field_related:*:future'], 'origins' => [$node]]],
      ...$urlEdges,
    ]), self::byPair(self::rows($store->edges())));
    self::assertSame([], \iterator_to_array($store->paths()));

    // Live and preview each follow the matching reference.
    $liveFilter = new Filter\PathFilter([Filter\Condition::eq('current', TRUE)]);
    $previewFilter = new Filter\PathFilter([Filter\Condition::eq('future', TRUE)]);
    self::assertSame(Id\NodeId::list([$liveNode]), self::ids($store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
      from: Id\NodeId::of($node),
      maxHops: 3,
      filter: $liveFilter,
    ))));
    self::assertSame(Id\NodeId::list([$draftNode]), self::ids($store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
      from: Id\NodeId::of($node),
      maxHops: 3,
      filter: $previewFilter,
    ))));
    self::assertEqualsCanonicalizing(Id\NodeId::list([$liveNode, $draftNode]), self::ids($store->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
      from: Id\NodeId::of($node),
      maxHops: 3,
    ))));
  }

  /**
   * Keys edges by "from > to", in order, each with the props in order.
   *
   * Stores return nodes and edges in no particular order.
   *
   * @param iterable<array{0: \Dpi\Graph\Id\NodeId|string, 1: \Dpi\Graph\Id\NodeId|string, 2: array<string, mixed>}> $edges
   *   The edges.
   *
   * @return array<string, array<string, mixed>>
   *   The edge props, keyed by pair.
   */
  private static function byPair(iterable $edges): array {
    $byPair = [];
    foreach ($edges as [$from, $to, $props]) {
      \ksort($props);
      $byPair["{$from} > {$to}"] = $props;
    }
    \ksort($byPair);
    return $byPair;
  }

  /**
   * Converts edges to the ends and props, in the format byPair() takes.
   *
   * @param iterable<\Dpi\Graph\Edge\Edge, \Dpi\Graph\Props\EdgePropsInterface> $edges
   *   The edges.
   *
   * @return list<array{0: \Dpi\Graph\Id\NodeId, 1: \Dpi\Graph\Id\NodeId, 2: array<string, mixed>}>
   *   The ends and props of each edge.
   */
  private static function rows(iterable $edges): array {
    $rows = [];
    foreach ($edges as $edge => $props) {
      $rows[] = [$edge->from->id(), $edge->to->id(), $props->toArray()];
    }
    return $rows;
  }

}
