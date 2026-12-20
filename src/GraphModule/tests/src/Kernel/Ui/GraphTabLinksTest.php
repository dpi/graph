<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\ParamConverter\ParamNotConvertedException;
use Drupal\Core\Url;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use function Safe\file_put_contents;

/**
 * Tests the links to and from a Graph tab.
 *
 * The links are the routes and local tasks, the operations, the link from each row to the graph of the row node, and
 * the page of a node by id.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(EntityGraphController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabLinksTest extends GraphTabTestBase {

  /**
   * Every entity type has a Graph route, and the entity types with pages have a tab.
   */
  public function testRoutes(): void {
    $routes = $this->container->get('router.route_provider');
    self::assertSame('/node/{node}/graph', $routes->getRouteByName('entity.node.graph')->getPath());
    // Without standalone media URLs, the page of a media item is the edit form.
    self::assertSame('/media/{media}/edit/graph', $routes->getRouteByName('entity.media.graph')->getPath());
    // A file and a paragraph have no page, so the Graph route has a separate path.
    self::assertSame('/file/{file}/graph', $routes->getRouteByName('entity.file.graph')->getPath());
    self::assertSame('/paragraph/{paragraph}/graph', $routes->getRouteByName('entity.paragraph.graph')->getPath());
    self::assertSame(EntityGraphController::class . '::access', $routes->getRouteByName('entity.file.graph')->getRequirement('_custom_access'));
    self::assertSame('node.view', $routes->getRouteByName('entity.node.graph')->getRequirement('_entity_access'));
    // The Graph tab of a config entity is on the edit form, for users who can edit the entity.
    self::assertSame('/admin/structure/types/manage/{node_type}/graph', $routes->getRouteByName('entity.node_type.graph')->getPath());
    self::assertSame('node_type.update', $routes->getRouteByName('entity.node_type.graph')->getRequirement('_entity_access'));

    $tasks = $this->container->get('plugin.manager.menu.local_task')->getDefinitions();
    $node = $tasks['graph.entity:node'] ?? NULL;
    self::assertIsArray($node);
    self::assertSame('entity.node.canonical', $node['base_route'] ?? NULL);
    $nodeType = $tasks['graph.entity:node_type'] ?? NULL;
    self::assertIsArray($nodeType);
    self::assertSame('entity.node_type.edit_form', $nodeType['base_route'] ?? NULL);
    self::assertArrayNotHasKey('graph.entity:file', $tasks);
    self::assertArrayNotHasKey('graph.entity:paragraph', $tasks);
  }

  /**
   * Tests that the Graph tab of a webform is in the tab group of the canonical page.
   *
   * The webform edit form (Build) is a tab of the canonical webform page, so the Graph tab is with the tabs of that
   * page.
   */
  public function testTabGroup(): void {
    $this->enableModules(['webform']);
    $this->container->get('router.builder')->rebuild();
    $localTasks = $this->container->get('plugin.manager.menu.local_task');
    $localTasks->clearCachedDefinitions();

    self::assertSame('/admin/structure/webform/manage/{webform}/elements/graph', $this->container->get('router.route_provider')->getRouteByName('entity.webform.graph')->getPath());
    $task = $localTasks->getDefinitions()['graph.entity:webform'] ?? NULL;
    self::assertIsArray($task);
    self::assertSame('entity.webform.canonical', $task['base_route'] ?? NULL);
  }

  /**
   * Each row has the operations of the row node.
   */
  public function testRowOperations(): void {
    $this->setCurrentUser($this->createUser(['access content', 'view media', 'view entity graph', 'edit any article content']));

    $editable = [];
    foreach ($this->table($this->image, 'used_by') as $row) {
      // The last column. With only totals, there is no Timing column.
      $cell = $row[3] ?? NULL;
      self::assertIsArray($cell);
      self::assertIsArray($cell['data'] ?? NULL);
      self::assertIsArray($cell['data']['#links'] ?? NULL);
      $editable[] = isset($cell['data']['#links']['edit']);
    }
    // The article can be edited, the page cannot.
    self::assertSame([TRUE, FALSE], $editable);
  }

  /**
   * Graph is an entity operation.
   */
  public function testOperation(): void {
    $entityTypeManager = $this->container->get('entity_type.manager');
    $operations = $entityTypeManager->getListBuilder('node')->getOperations($this->article);
    self::assertArrayHasKey('graph', $operations);
    self::assertSame('/node/' . $this->article->id() . '/graph', $operations['graph']['url']->toString());

    // A file has no page to show a tab on, so the operation is the way to the file graph.
    $file = $this->image->get('field_media_image')->entity;
    self::assertNotNull($file);
    $this->setCurrentUser($this->createUser(['access content', 'view media', 'view entity graph', 'access files overview']));
    $operations = $entityTypeManager->getListBuilder('file')->getOperations($file);
    self::assertArrayHasKey('graph', $operations);
    self::assertSame('/file/' . $file->id() . '/graph', $operations['graph']['url']->toString());

    $this->setCurrentUser($this->createUser(['access content']));
    self::assertArrayNotHasKey('graph', $entityTypeManager->getListBuilder('node')->getOperations($this->article));
  }

  /**
   * With no default graph or default connection, the Graph routes are not found, and there is no tab or operation.
   */
  public function testNoDefaultConnection(): void {
    $this->config('graph.settings')->set('default-connection', NULL)->save();
    $this->container->get('kernel')->rebuildContainer();

    foreach (['/node/' . $this->article->id() . '/graph', '/admin/graph/' . Bridge\Node\DrupalEntityNode::fromEntity($this->article)->id()] as $path) {
      try {
        $this->container->get('router.no_access_checks')->match($path);
        self::fail('Found ' . $path);
      }
      catch (ParamNotConvertedException) {
      }
    }
    self::assertFalse(Url::fromRoute('entity.node.graph', ['node' => $this->article->id()])->access());
    self::assertArrayNotHasKey('graph', $this->container->get('entity_type.manager')->getListBuilder('node')->getOperations($this->article));
  }

  /**
   * Tests that the page of an entity node, by id, redirects to the Graph tab of the entity.
   *
   * Content entities and config entities both redirect.
   */
  public function testRedirect(): void {
    $file = $this->image->get('field_media_image')->target_id;
    foreach ([
      [Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('media', (string) $this->image->id())), Url::fromRoute('entity.media.graph', ['media' => $this->image->id()])],
      [Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', (string) $file)), Url::fromRoute('entity.file.graph', ['file' => $file])],
      [Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('node_type', 'page')), Url::fromRoute('entity.node_type.graph', ['node_type' => 'page'])],
    ] as [$id, $tab]) {
      try {
        $this->container->get('router.no_access_checks')->match('/admin/graph/' . $id);
        self::fail('No redirect for ' . $id);
      }
      catch (EnforcedResponseException $e) {
        $response = $e->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame($tab->toString(), $response->getTargetUrl());
      }
    }
  }

  /**
   * Tests that the redirect keeps the raw query of the request.
   *
   * The soft navigation page state (ajax_page_state) is passed on to the Graph tab, so the Graph tab adds only the
   * assets the page has not loaded.
   */
  public function testRedirectQuery(): void {
    $id = Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('media', (string) $this->image->id()));
    $query = 'ajax_page_state%5Blibraries%5D=eJxLz8lPSsxRL0nNS8wpyczP0y9ILUrMyczPS8xJLSrIL0rMyQEAzK0Lvw&ajax_page_state%5Btheme%5D=stark';
    $requestStack = $this->container->get('request_stack');
    $request = Request::create('/admin/graph/' . $id . '?' . $query);
    $request->setSession($requestStack->getSession());
    $requestStack->push($request);
    try {
      $this->container->get('router.no_access_checks')->match('/admin/graph/' . $id);
      self::fail('No redirect for ' . $id);
    }
    catch (EnforcedResponseException $e) {
      $response = $e->getResponse();
      self::assertInstanceOf(RedirectResponse::class, $response);
      self::assertSame(Url::fromRoute('entity.media.graph', ['media' => $this->image->id()])->toString() . '?' . $query, $response->getTargetUrl());
    }
    finally {
      $requestStack->pop();
    }
  }

  /**
   * Each row links to the graph of the row node.
   */
  public function testRowLinks(): void {
    $file = $this->image->get('field_media_image')->target_id;
    self::assertSame([
      ['/admin/graph/' . Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('node_type', 'page'))],
      ['/admin/graph/' . Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('media', (string) $this->image->id()))],
      ['/admin/graph/' . Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', (string) $file))],
    ], \array_map($this->graphLinks(...), $this->table($this->page, 'uses')));
    self::assertSame([
      ['/admin/graph/' . Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('node', (string) $this->article->id()))],
      ['/admin/graph/' . Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('node', (string) $this->page->id()))],
    ], \array_map($this->graphLinks(...), $this->table($this->image, 'used_by')));
  }

  /**
   * Tests that the page of a file on disk node reads the node props from the graph.
   *
   * The node needs the props, which the id does not contain.
   */
  public function testFileOnDisk(): void {
    file_put_contents('public://hero.jpg', 'hero');
    $this->build();

    $row = $this->table($this->page, 'uses')[3] ?? [];
    [$link] = $this->graphLinks($row);
    $match = $this->container->get('router.no_access_checks')->match($link);
    $subject = $match['subject'] ?? NULL;
    self::assertInstanceOf(Source\FileSystem\LocalFileNode::class, $subject);
    self::assertSame('public://hero.jpg', (string) $subject->uri());
  }

  /**
   * Tests that the page of a node is not found for an id of no node, or for a node that is not in the graph.
   */
  public function testNotFound(): void {
    foreach (['nothing:12', Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('node', '999'))] as $id) {
      try {
        $this->container->get('router.no_access_checks')->match('/admin/graph/' . $id);
        self::fail('Found ' . $id);
      }
      catch (ParamNotConvertedException) {
      }
    }
  }

}
