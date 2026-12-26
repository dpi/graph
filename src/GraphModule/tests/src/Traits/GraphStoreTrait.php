<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Dpi\Graph\Traversal;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\graph\Settings\GraphSources;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;

/**
 * Builds graphs from the site and asks the graphs questions.
 */
trait GraphStoreTrait {

  // phpcs:disable PSR2.Classes.PropertyDeclaration,Drupal.WhiteSpace.ScopeIndent -- Property hooks are not understood yet.

  /**
   * The graph, in an in-memory SQLite database, with the site node factory.
   */
  protected AdapterGraphStore $graph {
    get => $this->graph ??= $this->newGraph();
  }

  // phpcs:enable

  /**
   * The namespaced store the test used, dropped in tearDown().
   */
  protected ?AdapterGraphStore $store = NULL;

  /**
   * Allows anonymous visitors to view content, media and test entities, the same as on a site.
   *
   * The site URLs in the graph are the URLs the visitor can see (Visitor). Only the permissions of the modules the test
   * installed are granted.
   */
  protected function letVisitorsView(): void {
    $permissions = \array_intersect(['access content', 'view media', 'view test entity'], \array_keys(\Drupal::service('user.permissions')->getPermissions()));
    $role = Role::load(RoleInterface::ANONYMOUS_ID) ?? Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous user']);
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    // The role permissions, computed before the role was created (when a page was saved), are not tagged with the
    // role.
    foreach (['cache.access_policy', 'cache.access_policy_memory'] as $bin) {
      $this->container->get($bin)->deleteAll();
    }
  }

  /**
   * Creates an empty graph, in an in-memory SQLite database, with the site node factory.
   */
  protected function newGraph(): AdapterGraphStore {
    $adapter = new Doctrine\SqlAdapter(DriverManager::getConnection([
      'driver' => 'pdo_sqlite',
      'memory' => TRUE,
    ]));
    $adapter->setNodeFactory($this->container->get(Node\NodeFactoryInterface::class));
    $graph = new AdapterGraphStore($adapter);
    $graph->ensureSchema();
    return $graph;
  }

  /**
   * Builds the graph from the entities the test created, one source at a time, the same as a seed.
   *
   * The sources are the files on disk, the entities, the menus and the block layout. The entities are loaded in every
   * revision state, past revisions included, so the tests can read each state. The main navigation and the footer are
   * the menus read (menuSource()).
   *
   * @param list<string> $entityTypeIds
   *   The entity types to load.
   * @param list<class-string<\Dpi\Graph\Source\GraphSourceInterface>> $sources
   *   The sources to load, in order. Default: the module sources.
   *
   * @return \Dpi\Graph\Bridge\Drupal\Source\EntityGraphSource
   *   The loaded entity source.
   */
  protected function build(array $entityTypeIds = ['file', 'media', 'node', 'paragraph', 'user'], array $sources = GraphSources::OWN): Bridge\Source\EntityGraphSource {
    $entities = $this->container->get(Bridge\Source\EntityGraphSource::class)
      ->withEntityTypes($entityTypeIds)
      ->withEntitySettings(new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::all()));
    foreach ($sources as $class) {
      $source = match ($class) {
        Bridge\Source\EntityGraphSource::class => $entities,
        Bridge\Source\MenuGraphSource::class => $this->menuSource(),
        default => $this->container->get($class),
      };
      self::assertInstanceOf(Source\GraphSourceInterface::class, $source);
      Source\GraphSourceLoader::load($source, $this->graph);
    }

    return $entities;
  }

  /**
   * Gets the menu source, set to read the main navigation and the footer.
   */
  protected function menuSource(): Bridge\Source\MenuGraphSource {
    return $this->container->get(Bridge\Source\MenuGraphSource::class)
      ->withMenuSettings(new Bridge\Source\MenuSettings(menus: ['main', 'footer']));
  }

  /**
   * Removes `origins` from props, to test the remaining props.
   *
   * @param array<string, mixed> $props
   *   The node or edge props.
   *
   * @return array<string, mixed>
   *   The props without `origins`.
   */
  protected static function withoutOrigins(array $props): array {
    unset($props[Sync\Origins::PROP]);
    return $props;
  }

  /**
   * Gets the graph node id of an entity.
   */
  protected static function nodeId(ContentEntityInterface $entity): Id\NodeId {
    return Bridge\Node\DrupalEntityNode::fromEntity($entity)->id();
  }

  /**
   * Gets the ids on the fewest-hops path.
   *
   * @return list<\Dpi\Graph\Id\NodeId>|null
   *   The node ids from $from to $to, or NULL when there is no path.
   */
  protected function path(Id\NodeId $from, Id\NodeId $to, bool $preview = FALSE, ?string $langcode = NULL): ?array {
    // Live follows current revisions, and preview follows future revisions. A language keeps the edges of that
    // language and the edges in every language.
    $edges = [Filter\Condition::eq($preview ? 'future' : 'current', TRUE)];
    if ($langcode !== NULL) {
      $edges[] = Filter\Condition::in('langcode', [$langcode, '*']);
    }
    return $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: $from,
      to: $to,
      maxHops: 10,
      filter: new Filter\PathFilter($edges),
    ))?->ids();
  }

  /**
   * Gets a namespace of the store of a connection.
   */
  protected function store(string $connection, string $namespace): AdapterGraphStore {
    return $this->store = new AdapterGraphStore($this->adapters()->get($connection)->withNamespace($namespace));
  }

  protected function adapters(): DependencyInjection\GraphAdapterLocator {
    /** @var \Dpi\Graph\DependencyInjection\GraphAdapterLocator */
    return $this->container->get(DependencyInjection\GraphAdapterLocator::class);
  }

  /**
   * @param \Dpi\Graph\Traversal\ReachableResult $reachable
   *   The result of reachable().
   *
   * @phpstan-return list<\Dpi\Graph\Id\NodeId>
   */
  protected static function ids(Traversal\ReachableResult $reachable): array {
    return $reachable->ids();
  }

}
