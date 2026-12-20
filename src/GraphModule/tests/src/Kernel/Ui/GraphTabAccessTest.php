<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;
use Drupal\entity_test\Entity\EntityTestExternal;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Controller\GraphNeighborhoodController;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Hook\GraphTabHooks;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\ForbiddenOperationsTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests who can view the Graph tab of an entity, and the graph page of a node.
 *
 * Access needs the view graph operation on the entity, allowed by the permission to view the graph of an entity, and
 * access to the entity. For a node without an entity, the permission decides.
 */
#[CoversClass(EntityGraphController::class)]
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(GraphNeighborhoodController::class)]
#[CoversClass(GraphEntities::class)]
#[CoversClass(GraphTabHooks::class)]
#[CoversClass(GraphRoutes::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabAccessTest extends GraphTabTestBase {

  use ForbiddenOperationsTrait;

  /**
   * The permissions to view the content, the media, and the graphs.
   */
  private const GRAPH = ['access content', 'view media', GraphTabAccess::TAB_PERMISSION];

  /**
   * Tests that the permission allows the operation on an entity of any type, content or config.
   *
   * The permission allows no other operation, not even the map operation. The map permission does not allow the tab.
   */
  public function testOperation(): void {
    $with = $this->createUser(self::GRAPH);
    $without = $this->createUser(['access content', 'view media', GraphTabAccess::MAP_PERMISSION]);
    $file = $this->image->get('field_media_image')->entity;
    self::assertInstanceOf(EntityInterface::class, $file);
    $nodeType = NodeType::load('article');
    self::assertNotNull($nodeType);

    foreach ([$this->article, $this->page, $this->image, $file, $nodeType] as $entity) {
      $name = $entity->getEntityTypeId() . ':' . $entity->id();
      self::assertTrue($entity->access(GraphTabAccess::TAB_OPERATION, $with), $name);
      self::assertFalse($entity->access(GraphTabAccess::MAP_OPERATION, $with), $name);
      self::assertFalse($entity->access(GraphTabAccess::TAB_OPERATION, $without), $name);
      self::assertTrue($entity->access(GraphTabAccess::MAP_OPERATION, $without), $name);
    }

    self::assertFalse($this->article->access('update', $with));
    self::assertTrue($this->article->access('view', $without));
  }

  /**
   * Tests that the administer permission of an entity type also allows the operation, as for any entity operation.
   */
  public function testAdministerPermission(): void {
    $admin = $this->createUser(['administer media']);
    self::assertTrue($this->image->access(GraphTabAccess::TAB_OPERATION, $admin));
    self::assertFalse($this->article->access(GraphTabAccess::TAB_OPERATION, $admin));
  }

  /**
   * Tests that the Graph routes check the operation and access to the entity.
   *
   * Access to the entity is viewing the entity, or editing a config entity. The controller checks access to a file
   * (GraphTabAccess::viewEntity()), so the file route has no entity access requirement.
   */
  public function testRoutes(): void {
    $routes = $this->container->get('router.route_provider');
    foreach (['node' => 'node.view', 'media' => 'media.view', 'file' => NULL, 'paragraph' => 'paragraph.view', 'node_type' => 'node_type.update'] as $type => $entityAccess) {
      $route = $routes->getRouteByName("entity.{$type}.graph");
      self::assertFalse($route->hasRequirement('_permission'), $type);
      self::assertSame($entityAccess, $route->getRequirement('_entity_access'), $type);
      self::assertSame(EntityGraphController::class . '::access', $route->getRequirement('_custom_access'), $type);
    }

    $node = $routes->getRouteByName('graph.node');
    self::assertFalse($node->hasRequirement('_permission'));
    self::assertSame(GraphController::class . '::access', $node->getRequirement('_custom_access'));
    $neighborhood = $routes->getRouteByName('graph.neighborhood');
    self::assertFalse($neighborhood->hasRequirement('_permission'));
    self::assertSame(GraphNeighborhoodController::class . '::access', $neighborhood->getRequirement('_custom_access'));
  }

  /**
   * Tests that the Graph tab of an entity is for users who can view the entity graph and the entity.
   *
   * The route checks apply to any account.
   */
  public function testTab(): void {
    $with = $this->createUser(self::GRAPH);
    self::assertTrue($this->tab($this->article)->access($with));
    self::assertTrue($this->tab($this->image)->access($with));
    // For the account checked, not the current user.
    self::assertFalse($this->tab($this->article)->access($this->createUser(['access content'])));

    // Without the permission.
    $without = $this->createUser(['access content', 'view media', GraphTabAccess::MAP_PERMISSION]);
    self::assertFalse($this->tab($this->article)->access($without));
    self::assertFalse($this->tab($this->image)->access($without));

    // Without access to the entity.
    $noMedia = $this->createUser(['access content', GraphTabAccess::TAB_PERMISSION]);
    self::assertTrue($this->tab($this->article)->access($noMedia));
    self::assertFalse($this->tab($this->image)->access($noMedia));
    $this->article->setUnpublished()->save();
    $this->container->get('entity_type.manager')->getAccessControlHandler('node')->resetCache();
    self::assertFalse($this->tab($this->article)->access($with));

    // The tab of a config entity, for users who can edit the config entity.
    $nodeType = Url::fromRoute('entity.node_type.graph', ['node_type' => 'article']);
    self::assertFalse($nodeType->access($with));
    self::assertTrue($nodeType->access($this->createUser([...self::GRAPH, 'administer content types'])));
    // That is the administer permission of the content type, so the permission allows every operation, including the
    // graph operation.
    self::assertTrue($nodeType->access($this->createUser(['administer content types'])));
  }

  /**
   * Tests that the graph page of a node is for users who can view the graph of the node entity.
   *
   * A node without an entity, such as the front page, is for users with the permission.
   */
  public function testGraphPage(): void {
    $article = Bridge\Node\DrupalEntityNode::fromEntity($this->article);
    $front = $this->loadNode(Bridge\Node\FrontNode::ID);

    $this->setUpCurrentUser([], self::GRAPH);
    self::assertTrue($this->pageAccess($article));
    self::assertTrue($this->pageAccess($front));
    self::assertTrue(Url::fromRoute('graph.node', ['subject' => Bridge\Node\FrontNode::ID])->access());

    $this->setUpCurrentUser([], ['access content', 'view media']);
    self::assertFalse($this->pageAccess($article));
    self::assertFalse($this->pageAccess($front));
    self::assertFalse(Url::fromRoute('graph.node', ['subject' => Bridge\Node\FrontNode::ID])->access());

    // Without access to the entity.
    $this->setUpCurrentUser([], ['access content', GraphTabAccess::TAB_PERMISSION]);
    self::assertFalse($this->pageAccess(Bridge\Node\DrupalEntityNode::fromEntity($this->image)));
    self::assertTrue($this->pageAccess($this->loadNode(Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('node_type', 'article'))->value)));
  }

  /**
   * Tests that the Graph operation of an entity listing follows the tab access.
   */
  public function testGraphOperation(): void {
    $listBuilder = $this->container->get('entity_type.manager')->getListBuilder('node');
    $this->setUpCurrentUser([], self::GRAPH);
    self::assertArrayHasKey('graph', $listBuilder->getOperations($this->article));
    $this->setUpCurrentUser([], ['access content', GraphTabAccess::MAP_PERMISSION]);
    self::assertArrayNotHasKey('graph', $listBuilder->getOperations($this->article));
  }

  /**
   * Tests the Graph tab URL and operation of an entity whose page is a URL of another site.
   *
   * The entity class returns http://example.com for the canonical URL, which is not a route of the site. The tab is
   * still under the canonical link template.
   */
  public function testExternalPage(): void {
    $this->enableModules(['entity_test']);
    $this->installEntitySchema('entity_test_external');
    $this->container->get('router.builder')->rebuild();
    $entity = EntityTestExternal::create(['name' => 'Elsewhere']);
    $entity->save();
    self::assertFalse($entity->toUrl('canonical')->isRouted());

    $url = GraphRoutes::entityUrl($entity);
    self::assertSame('entity.entity_test_external.graph', $url->getRouteName());
    self::assertSame(['entity_test_external' => $entity->id()], $url->getRouteParameters());
    self::assertStringEndsWith('/entity_test_external/' . $entity->id() . '/graph', $url->toString());

    $this->setUpCurrentUser([], [...self::GRAPH, 'administer entity_test content']);
    $hooks = $this->container->get(GraphTabHooks::class);
    self::assertInstanceOf(GraphTabHooks::class, $hooks);
    $operations = $hooks->entityOperation($entity, new CacheableMetadata());
    $operation = $operations['graph']['url'] ?? NULL;
    self::assertInstanceOf(Url::class, $operation);
    self::assertSame($url->toString(), $operation->toString());
  }

  /**
   * Tests that a module can forbid the graph of an entity.
   *
   * Forbidding the operation removes the Graph tab, the graph page, the Graph operation and the map around the entity,
   * whatever the user permissions. The entity is still listed on the tabs of other entities.
   */
  public function testForbidden(): void {
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->forbid(GraphTabAccess::TAB_OPERATION, $this->article);
    $user = $this->setUpCurrentUser([], [...self::GRAPH, GraphTabAccess::MAP_PERMISSION]);

    self::assertFalse($this->article->access(GraphTabAccess::TAB_OPERATION));
    self::assertTrue($this->article->access(GraphTabAccess::MAP_OPERATION));
    self::assertTrue($this->article->access('view'));
    self::assertFalse($this->tab($this->article)->access($user));
    self::assertFalse($this->pageAccess(Bridge\Node\DrupalEntityNode::fromEntity($this->article)));
    self::assertArrayNotHasKey('graph', $this->container->get('entity_type.manager')->getListBuilder('node')->getOperations($this->article));
    self::assertFalse(Url::fromRoute('graph.neighborhood', ['id' => Bridge\Node\DrupalEntityNode::fromEntity($this->article)->id()->value])->access());

    // The image tab and page are available to the user, and list the article.
    self::assertTrue($this->tab($this->image)->access($user));
    self::assertTrue(Url::fromRoute('graph.neighborhood', ['id' => Bridge\Node\DrupalEntityNode::fromEntity($this->image)->id()->value])->access());
    self::assertStringContainsString('Hello', $this->html($this->page($this->image)));
  }

  /**
   * Gets the Graph tab URL of an entity.
   */
  private function tab(EntityInterface $entity): Url {
    return Url::fromRoute("entity.{$entity->getEntityTypeId()}.graph", [$entity->getEntityTypeId() => $entity->id()]);
  }

  /**
   * Checks whether the current user can view the graph page of a node, with the page access check.
   */
  private function pageAccess(Node\NodeInterface $node): bool {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(GraphController::class)->access($node)->isAllowed();
  }

  private function loadNode(string $id): Node\NodeInterface {
    $node = $this->graph->loadNode(Id\NodeId::of($id));
    self::assertNotNull($node);

    return $node->node;
  }

}
