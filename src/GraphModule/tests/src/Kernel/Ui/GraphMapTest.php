<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\EventSubscriber\GraphConnectionsSubscriber;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\GraphButtonStyle;
use Drupal\graph\Settings\GraphMapLayout;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Controller\GraphNeighborhoodController;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Hook\GraphTabHooks;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Ui\Routing\GraphRouteSubscriber;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\MapData;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\ForbiddenOperationsTrait;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests the map on the Graph tab.
 *
 * The tests cover who can view the map (the view graph map operation on an entity, allowed by a permission), the map
 * endpoint and the endpoint response, and the map settings. Turning the map off removes the map and the endpoint.
 *
 * @phpstan-type Neighborhood array{hops: int, truncated: bool, took: float|int|null, connection: string|null, nodes: list<array<string, mixed>>, edges: list<MapEdge>}
 *
 * @phpstan-import-type MapEdge from MapData
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(GraphNeighborhoodController::class)]
#[CoversClass(MapData::class)]
#[CoversClass(GraphEntities::class)]
#[CoversClass(GraphTabHooks::class)]
#[CoversClass(GraphRouteSubscriber::class)]
#[CoversClass(GraphConnectionsSubscriber::class)]
#[CoversClass(GraphPresetForm::class)]
#[CoversClass(GraphSettingsForm::class)]
#[CoversClass(GraphSettings::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphMapTest extends GraphTabTestBase {

  use ForbiddenOperationsTrait;
  use SchemaCheckTestTrait;

  /**
   * The permissions to view the graph, the map, and the entities around the image.
   */
  private const MAP = ['access content', 'view media', 'view entity graph', GraphTabAccess::MAP_PERMISSION];

  protected function setUp(): void {
    parent::setUp();
    $this->useGraph();
  }

  /**
   * Tests that each graph permission is restricted, and says what the graph may expose.
   */
  public function testPermissions(): void {
    $permissions = $this->container->get('user.permissions')->getPermissions();
    foreach (['administer graph', 'view entity graph', GraphTabAccess::MAP_PERMISSION] as $name) {
      $permission = $permissions[$name] ?? NULL;
      self::assertIsArray($permission, $name);
      self::assertSame('graph', $permission['provider'] ?? NULL, $name);
      self::assertTrue($permission['restrict access'] ?? FALSE, $name);
      $description = $permission['description'] ?? NULL;
      self::assertTrue(\is_string($description) || $description instanceof \Stringable, $name);
      self::assertStringContainsString('The graph may expose information about data on or outside of the site the user may not have direct access to.', (string) $description, $name);
    }
  }

  /**
   * Tests that the permission allows the operation on an entity of any type, content or config.
   *
   * The permission allows no other operation.
   */
  public function testOperation(): void {
    $with = $this->createUser(['access content', 'view media', GraphTabAccess::MAP_PERMISSION]);
    $without = $this->createUser(['access content', 'view media', 'view entity graph']);
    $file = $this->image->get('field_media_image')->entity;
    self::assertInstanceOf(EntityInterface::class, $file);
    $nodeType = NodeType::load('article');
    self::assertNotNull($nodeType);

    foreach ([$this->article, $this->page, $this->image, $file, $nodeType] as $entity) {
      $name = $entity->getEntityTypeId() . ':' . $entity->id();
      self::assertTrue($entity->access(GraphTabAccess::MAP_OPERATION, $with), $name);
      self::assertFalse($entity->access(GraphTabAccess::MAP_OPERATION, $without), $name);
    }

    // The permission is for the map only.
    self::assertFalse($this->article->access('update', $with));
    self::assertFalse($this->image->access('delete', $with));
    // The operation is not viewing. A user who can view the entity, but not the map, can still view the entity.
    self::assertTrue($this->article->access('view', $without));
  }

  /**
   * Tests that the administer permission of an entity type also allows the operation, as for any entity operation.
   */
  public function testAdministerPermission(): void {
    $admin = $this->createUser(['administer media']);
    self::assertTrue($this->image->access(GraphTabAccess::MAP_OPERATION, $admin));
    self::assertFalse($this->article->access(GraphTabAccess::MAP_OPERATION, $admin));
  }

  /**
   * The map is for users who can view the map.
   */
  public function testAccess(): void {
    // The user from the base class, who can view the Graph tab but not the map.
    self::assertNull($this->map($this->image));
    $html = $this->html($this->page($this->image));
    self::assertStringNotContainsString('data-graph-map', $html);
    self::assertStringContainsString('Used by', $html);

    $this->setUpCurrentUser([], self::MAP);
    $map = $this->map($this->image);
    self::assertNotNull($map);
    self::assertSame('/admin/graph/' . UiPinto\GraphMap::ID . '/neighborhood', $map->endpoint);
    self::assertSame(self::nodeId($this->image)->value, $map->subject);
    self::assertSame('hero.jpg', $map->label);
    self::assertSame(1, $map->hops);
    self::assertSame(1, $map->expand);
    self::assertSame('forceatlas2', $map->layout);
    self::assertSame(GraphSettings::NEIGHBORHOOD_MAX_HOPS, $map->maxHops);
    self::assertSame(GraphSettings::NEIGHBORHOOD_MAX_NODES, $map->maxNodes);

    $html = $this->html($this->page($this->image));
    self::assertStringContainsString('data-graph-map', $html);
    self::assertStringContainsString('data-subject="' . self::nodeId($this->image)->value . '"', $html);
    self::assertStringContainsString('data-endpoint="/admin/graph/' . UiPinto\GraphMap::ID . '/neighborhood"', $html);
    self::assertStringContainsString('Focus on hero.jpg', $html);
    self::assertStringContainsString('data-graph-map-fullscreen', $html);
    self::assertStringContainsString('data-graph-map-took', $html);
    self::assertStringContainsString('data-layout="forceatlas2"', $html);
  }

  /**
   * Tests that the settings form saves each layout, and the map uses the layout.
   *
   * A layout that does not exist is rejected.
   */
  public function testLayout(): void {
    $this->setUpCurrentUser([], self::MAP);
    foreach (GraphMapLayout::cases() as $layout) {
      $form_state = $this->submitSettingsForm(['hops' => 1, 'expand' => 1, 'layout' => $layout->value]);
      self::assertSame([], $form_state->getErrors(), $layout->value);
      self::assertSame($layout->value, $this->config('graph.settings')->get('neighborhood.layout'));
      self::assertSame($layout, $this->container->get(GraphSettings::class)->mapLayout);
      self::assertSame($layout->value, $this->map($this->article)?->layout);
      self::assertStringContainsString('data-layout="' . $layout->value . '"', $this->html($this->page($this->article)));
    }

    $form_state = $this->submitSettingsForm(['hops' => 1, 'expand' => 1, 'layout' => 'dagre']);
    self::assertArrayHasKey('neighborhood][layout', $form_state->getErrors());
    self::assertSame(GraphMapLayout::Circle->value, $this->savedSettings()->get('neighborhood.layout'));
  }

  /**
   * Tests that the settings form saves each button style, and the map uses the style.
   *
   * A style that does not exist is rejected. Each button, each toggle, and the hops per expand have a key.
   */
  public function testButtonStyle(): void {
    $this->setUpCurrentUser([], self::MAP);
    foreach (GraphButtonStyle::cases() as $style) {
      $form_state = (new FormState())->setValues(['button-style' => $style->value]);
      $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
      self::assertSame([], $form_state->getErrors(), $style->value);
      self::assertSame($style->value, $this->config('graph.settings')->get('button-style'));
      self::assertSame($style, $this->container->get(GraphSettings::class)->buttonStyle);
      self::assertSame($style->value, $this->map($this->article)?->buttonStyle);
      self::assertStringContainsString('data-button-style="' . $style->value . '"', $this->html($this->page($this->article)));
    }

    $form_state = (new FormState())->setValues(['button-style' => 'icon_text']);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertArrayHasKey('button-style', $form_state->getErrors());
    self::assertSame(GraphButtonStyle::IconText->value, $this->savedSettings()->get('button-style'));

    $html = $this->html($this->page($this->article));
    foreach (['expand' => 'e', 'focus' => '.', 'fit' => '0', 'reset' => 'backspace', 'fullscreen' => 'f'] as $button => $key) {
      self::assertStringContainsString('data-graph-map-' . $button . ' data-graph-map-key="' . $key . '"', $html);
    }
    foreach (['u', 'b', 'arrowup arrowdown'] as $key) {
      self::assertStringContainsString('data-graph-map-key="' . $key . '"', $html);
    }
  }

  /**
   * Tests that the map uses the hops from the settings, at first and per Expand.
   */
  public function testHops(): void {
    $this->setUpCurrentUser([], self::MAP);
    $this->config('graph.settings')->set('neighborhood.hops', 3)->set('neighborhood.expand', 2)->save();

    $map = $this->map($this->article);
    self::assertNotNull($map);
    self::assertSame(3, $map->hops);
    self::assertSame(2, $map->expand);
    $html = $this->html($this->page($this->article));
    self::assertStringContainsString('data-hops="3"', $html);
    self::assertStringContainsString('data-expand="2"', $html);
  }

  /**
   * Tests that disabling Expand in the settings removes the Expand button.
   *
   * The hops per expand, which clicking a node still expands by, and the other buttons stay.
   */
  public function testExpandDisabled(): void {
    $this->setUpCurrentUser([], self::MAP);
    $html = $this->html($this->page($this->article));
    self::assertStringContainsString('data-graph-map-expand', $html);
    self::assertStringContainsString('data-graph-map-step', $html);

    $form_state = $this->submitSettingsForm(['buttons' => ['expand' => ['enabled' => NULL]]]);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('neighborhood.buttons.expand.enabled'));
    self::assertFalse($this->container->get(GraphSettings::class)->mapExpandEnabled);
    $this->assertConfigSchemaByName('graph.settings');

    $map = $this->map($this->article);
    self::assertNotNull($map);
    self::assertFalse($map->expandEnabled);
    $html = $this->html($this->page($this->article));
    self::assertStringNotContainsString('data-graph-map-expand', $html);
    self::assertStringContainsString('data-graph-map-step', $html);
    self::assertStringContainsString('Click it to show what is around it, by the hops per expand', $html);
    foreach (['focus', 'fit', 'reset', 'fullscreen'] as $button) {
      self::assertStringContainsString('data-graph-map-' . $button . ' ', $html);
    }
  }

  /**
   * Tests that disabling soft navigation removes htmx.
   *
   * With soft navigation, the map has the htmx attributes that swap the page around the map for the graph page of a
   * node, and keep the map by id. The page has htmx. When disabled in the settings, the map has neither, and the page
   * has no htmx.
   */
  public function testSoftNavigationDisabled(): void {
    $this->setUpCurrentUser([], self::MAP);
    $map = $this->map($this->article);
    self::assertNotNull($map);
    self::assertTrue($map->softNavigation);
    [$html, $libraries] = $this->rendered($this->page($this->article));
    foreach ([
      'id="' . UiPinto\GraphMap::HTML_ID . '"',
      'data-soft-navigation',
      'data-hx-select="' . UiPinto\GraphMap::PAGE . '"',
      'data-hx-target="' . UiPinto\GraphMap::PAGE . '"',
      'data-hx-swap="outerHTML"',
      'data-hx-push-url="true"',
      'data-hx-sync="this:replace"',
      'data-hx-preserve',
      'data-hx-headers="{&quot;' . UiPinto\GraphMap::HEADER . '&quot;:&quot;soft&quot;}"',
      // Beside the kept map, the node of the page, which the map follows.
      UiPinto\GraphMap::NEXT . ' data-subject="',
    ] as $attribute) {
      self::assertStringContainsString($attribute, $html);
    }
    self::assertContains('core/drupal.htmx', $libraries);

    $form_state = $this->submitSettingsForm(['soft-navigation' => NULL]);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('neighborhood.soft-navigation'));
    self::assertFalse($this->container->get(GraphSettings::class)->mapSoftNavigationEnabled);
    $this->assertConfigSchemaByName('graph.settings');

    $map = $this->map($this->article);
    self::assertNotNull($map);
    self::assertFalse($map->softNavigation);
    [$html] = $this->rendered($this->page($this->article));
    self::assertStringContainsString('data-graph-map', $html);
    self::assertStringNotContainsString(UiPinto\GraphMap::NEXT, $html);
    self::assertStringNotContainsString('id="' . UiPinto\GraphMap::HTML_ID . '"', $html);
    // The revision control has htmx attributes too, so only the map is checked.
    self::assertSame(1, \preg_match('~<section class="graph-map".*?</section>~s', $html, $map));
    self::assertStringNotContainsString('data-soft-navigation', $map[0]);
    self::assertStringNotContainsString('data-hx-', $map[0]);
  }

  /**
   * Tests that a module can forbid the map of an entity.
   *
   * Forbidding the operation removes the map from the Graph tab of the entity, and the endpoint, whatever the user
   * permissions. The entity is still on the maps of other entities.
   */
  public function testForbidden(): void {
    $this->useGraph();
    $this->forbid(GraphTabAccess::MAP_OPERATION, $this->image);
    $this->setUpCurrentUser([], self::MAP);

    self::assertFalse($this->image->access(GraphTabAccess::MAP_OPERATION));
    self::assertTrue($this->image->access('view'));
    self::assertNull($this->map($this->image));
    self::assertFalse($this->endpointAccess(self::nodeId($this->image)->value));

    self::assertNotNull($this->map($this->article));
    self::assertTrue($this->endpointAccess(self::nodeId($this->article)->value));
    self::assertContains(self::nodeId($this->image)->value, \array_column($this->neighborhood($this->article)['nodes'], 'id'));
  }

  /**
   * The route of the endpoint.
   */
  public function testEndpointRoute(): void {
    $route = $this->container->get('router.route_provider')->getRouteByName('graph.neighborhood');
    self::assertSame('/admin/graph/{id}/neighborhood', $route->getPath());
    self::assertSame(GraphNeighborhoodController::class, $route->getDefault('_controller'));
    // No permission requirement. The graph and map permissions are checked by the operations, in the custom access.
    self::assertFalse($route->hasRequirement('_permission'));
    self::assertSame(GraphNeighborhoodController::class . '::access', $route->getRequirement('_custom_access'));
    self::assertTrue($route->getOption('_admin_route'));
    self::assertSame('/admin/graph/drupal%3Aentity%3Anode%3A2/neighborhood', Url::fromRoute('graph.neighborhood', ['id' => 'drupal:entity:node:2'])->toString());
  }

  /**
   * The endpoint is for users who can view the map.
   */
  public function testEndpointAccess(): void {
    $image = self::nodeId($this->image)->value;

    $this->setUpCurrentUser([], self::MAP);
    self::assertTrue($this->endpointAccess($image));
    // A node without an entity, such as the front page, is checked by the permission.
    self::assertTrue($this->endpointAccess(Bridge\Node\FrontNode::ID));
    // A node that is not in the graph, or no node id at all.
    self::assertFalse($this->endpointAccess('drupal:entity:node:99'));
    self::assertFalse($this->endpointAccess('nonsense'));

    // Without the map permission.
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph']);
    self::assertFalse($this->endpointAccess($image));
    self::assertFalse($this->endpointAccess(Bridge\Node\FrontNode::ID));

    // Without the Graph tab permission.
    $this->setUpCurrentUser([], ['access content', 'view media', GraphTabAccess::MAP_PERMISSION]);
    self::assertFalse($this->endpointAccess($image));

    // Without access to view the entity.
    $this->setUpCurrentUser([], ['access content', 'view entity graph', GraphTabAccess::MAP_PERMISSION]);
    self::assertFalse($this->endpointAccess($image));
    self::assertTrue($this->endpointAccess(self::nodeId($this->article)->value));
  }

  /**
   * Tests that the neighborhood has the nodes within the hops asked for, by the ticked references, and every edge
   * between those nodes.
   */
  public function testNeighborhood(): void {
    $this->setUpCurrentUser([], self::MAP);
    $article = self::nodeId($this->article)->value;
    $image = self::nodeId($this->image)->value;
    $related = 'drupal:entity:node:3';
    $type = 'drupal:config:node_type:article';

    $both = $this->neighborhood($this->article);
    self::assertSame(1, $both['hops']);
    self::assertFalse($both['truncated']);
    self::assertEqualsCanonicalizing([$article => 0, $image => 1, $type => 1, $related => 1], \array_column($both['nodes'], 'hops', 'id'));
    self::assertEqualsCanonicalizing([
      ['from' => $article, 'to' => $image, 'relation' => 'reference', 'field' => 'field_hero'],
      ['from' => $article, 'to' => $type, 'relation' => 'bundle', 'field' => 'type'],
      ['from' => $related, 'to' => $article, 'relation' => 'reference', 'field' => 'field_related'],
      ['from' => $related, 'to' => $type, 'relation' => 'bundle', 'field' => 'type'],
    ], $both['edges']);
    self::assertSame([
      'id' => $article,
      'label' => 'Hello',
      'kind' => 'content',
      'type' => 'Article (Content)',
      'hops' => 0,
      'url' => '/node/2',
      'graph' => '/admin/graph/drupal%3Aentity%3Anode%3A2',
    ], $both['nodes'][0]);

    // Only the nodes the node uses. Only the nodes that use the node. Neither, so only the node itself.
    $uses = $this->neighborhood($this->article, usedBy: FALSE);
    self::assertEqualsCanonicalizing([$article, $image, $type], \array_column($uses['nodes'], 'id'));
    self::assertCount(2, $uses['edges']);
    $usedBy = $this->neighborhood($this->article, uses: FALSE);
    self::assertSame([$article, $related], \array_column($usedBy['nodes'], 'id'));
    self::assertSame([['from' => $related, 'to' => $article, 'relation' => 'reference', 'field' => 'field_related']], $usedBy['edges']);
    $neither = $this->neighborhood($this->article, uses: FALSE, usedBy: FALSE);
    self::assertSame([$article], \array_column($neither['nodes'], 'id'));
    self::assertSame([], $neither['edges']);

    // One edge further: the file of the image and the paragraph that contains the image, not yet the page that contains
    // the paragraph.
    $two = \array_column($this->neighborhood($this->article, hops: 2)['nodes'], 'hops', 'id');
    self::assertSame(2, $two['drupal:entity:file:1'] ?? NULL);
    self::assertSame(2, $two['drupal:entity:paragraph:1'] ?? NULL);
    self::assertArrayNotHasKey(self::nodeId($this->page)->value, $two);

    // Hops are kept between 1 and GraphSettings::NEIGHBORHOOD_MAX_HOPS.
    self::assertSame(GraphSettings::NEIGHBORHOOD_MAX_HOPS, $this->neighborhood($this->article, hops: 99)['hops']);
    self::assertSame(1, $this->neighborhood($this->article, hops: 0)['hops']);
  }

  /**
   * Tests that a hop is an edge, whatever the node at the other end is.
   *
   * The paragraphs, which are carriers that lead on to the image, are on the map, one edge at a time. Each edge is an
   * edge of the graph, not an edge that skips past the paragraphs.
   */
  public function testHopEdges(): void {
    $this->setUpCurrentUser([], self::MAP);
    $page = self::nodeId($this->page)->value;
    $image = self::nodeId($this->image)->value;
    // The page contains the accordion, which contains the item, which contains the image.
    $accordion = 'drupal:entity:paragraph:2';
    $item = 'drupal:entity:paragraph:1';

    $uses = $this->neighborhood($this->page, usedBy: FALSE, hops: 3);
    $hops = \array_column($uses['nodes'], 'hops', 'id');
    self::assertSame([1, 2, 3], [$hops[$accordion] ?? NULL, $hops[$item] ?? NULL, $hops[$image] ?? NULL]);
    $edges = \array_map(static fn (array $edge): string => $edge['from'] . '>' . $edge['to'], $uses['edges']);
    self::assertContains($page . '>' . $accordion, $edges);
    self::assertContains($accordion . '>' . $item, $edges);
    self::assertContains($item . '>' . $image, $edges);
    self::assertNotContains($page . '>' . $image, $edges);
    self::assertContains(['from' => $page, 'to' => $accordion, 'relation' => 'reference', 'field' => 'field_content'], $uses['edges']);

    $usedBy = \array_column($this->neighborhood($this->image, uses: FALSE)['nodes'], 'hops', 'id');
    self::assertSame(1, $usedBy[$item] ?? NULL);
    self::assertArrayNotHasKey($page, $usedBy);
  }

  /**
   * Tests that reach and anchors shape the sections of the Graph tab, not the map.
   *
   * With Full reach and an anchor, the map still has one edge per hop.
   */
  public function testReachAnchors(): void {
    $this->setUpCurrentUser([], self::MAP);
    $before = $this->neighborhood($this->article);

    $this->setPreset([
      'uses-reach' => 'full',
      'used-by-reach' => 'full',
      'uses-anchors' => [['type' => 'media']],
    ]);
    $after = $this->neighborhood($this->article);
    self::assertEqualsCanonicalizing(\array_column($before['nodes'], 'hops', 'id'), \array_column($after['nodes'], 'hops', 'id'));
    self::assertEqualsCanonicalizing($before['edges'], $after['edges']);
    self::assertNotContains('drupal:entity:file:1', \array_column($after['nodes'], 'id'));
  }

  /**
   * Tests that a node that is not in the graph has no map, as the map would show nothing around the node.
   *
   * An example is a content type when the bundle feature is off.
   */
  public function testNotInGraph(): void {
    $this->setUpCurrentUser([], [...self::MAP, 'administer content types']);
    $nodeType = NodeType::load('article');
    self::assertNotNull($nodeType);
    $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($nodeType);
    self::assertNotNull($this->tab($node)->map);

    $this->graph->deleteNode($node->id());
    self::assertNull($this->tab($node)->map);
    self::assertStringNotContainsString('data-graph-map', $this->html(($this->tab($node))()));
  }

  /**
   * Tests that a URL of the site is a node like any other, with one edge per hop.
   *
   * With the locators as carriers, the map from a page shows the canonical URL of the page, then the alias, then the
   * redirect to the alias and the links to the alias, then the links to the redirect. Each URL leads on to a page. The
   * front page leads to the page URL. Back from the front page, there is only the site URL of the front page, which is
   * another carrier, so neither is on the map. From the article, the URL the article links to that leads nowhere is not
   * on the map either. With no carriers, each URL is on the map. Each edge is an edge of the graph, from the link to
   * the URL, not an edge to the page past the URLs.
   */
  public function testUrls(): void {
    $this->setUpCurrentUser([], self::MAP);
    $page = self::nodeId($this->page);
    $article = self::nodeId($this->article);
    $related = Id\NodeId::of('drupal:entity:node:3');
    $canonical = $this->url('/node/1');
    $alias = $this->url('/about');
    $old = $this->url('/old-about');
    $contact = $this->url('/contact');
    $front = new Bridge\Node\FrontNode('/node/1');
    $this->graph->upsertNode($front->id(), $front->props());
    $this->link($alias, $canonical, Bridge\Source\Edge\Relation::ALIAS);
    $this->link($canonical, $page, Bridge\Source\Edge\Relation::CANONICAL);
    $this->link($old, $alias, Bridge\Source\Edge\Relation::REDIRECT);
    $this->link($article, $old, Bridge\Source\Edge\Relation::LINK, 'body');
    $this->link($article, $contact, Bridge\Source\Edge\Relation::LINK, 'body');
    $this->link($related, $alias, Bridge\Source\Edge\Relation::LINK, 'body');
    $this->link($front->id(), $canonical, Bridge\Source\Edge\Relation::FRONT_PAGE_PATH);
    // The site URL of the front page, as in the graph the test builds.
    $home = Bridge\Node\UrlNode::for('http://localhost/');
    $locators = [['kind' => Bridge\Node\EntityKind::Locator->value]];
    $this->setPreset(['used-by-carriers' => $locators, 'uses-carriers' => $locators]);

    $usedBy = $this->neighborhood($this->page, uses: FALSE, hops: 4);
    self::assertEqualsCanonicalizing([
      $page->value => 0,
      $canonical->value => 1,
      $alias->value => 2,
      $old->value => 3,
      $related->value => 3,
      $article->value => 4,
    ], \array_column($usedBy['nodes'], 'hops', 'id'));
    self::assertEqualsCanonicalizing([
      ['from' => $canonical->value, 'to' => $page->value, 'relation' => 'canonical', 'field' => ''],
      ['from' => $alias->value, 'to' => $canonical->value, 'relation' => 'alias', 'field' => ''],
      ['from' => $old->value, 'to' => $alias->value, 'relation' => 'redirect', 'field' => ''],
      ['from' => $related->value, 'to' => $alias->value, 'relation' => 'link', 'field' => 'body'],
      ['from' => $article->value, 'to' => $old->value, 'relation' => 'link', 'field' => 'body'],
      ['from' => $related->value, 'to' => $article->value, 'relation' => 'reference', 'field' => 'field_related'],
    ], $usedBy['edges']);

    // The URL an article links to, which leads on to a page one hop away, and no edge to the page past the URLs.
    $uses = $this->neighborhood($this->article, usedBy: FALSE);
    self::assertContains(['from' => $article->value, 'to' => $old->value, 'relation' => 'link', 'field' => 'body'], $uses['edges']);
    self::assertNotContains($contact->value, \array_column($uses['nodes'], 'id'));
    self::assertNotContains($page->value, \array_column($uses['nodes'], 'id'));

    $this->setPreset(['used-by-carriers' => [], 'uses-carriers' => []]);
    $usedBy = \array_column($this->neighborhood($this->page, uses: FALSE, hops: 3)['nodes'], 'hops', 'id');
    self::assertSame([2, 3], [$usedBy[$front->id()->value] ?? NULL, $usedBy[$home->value] ?? NULL]);
    self::assertContains($contact->value, \array_column($this->neighborhood($this->article, usedBy: FALSE)['nodes'], 'id'));
  }

  /**
   * Tests that a node the user cannot view is not in the neighborhood, and neither are the node edges.
   */
  public function testNeighborhoodAccess(): void {
    $this->setUpCurrentUser([], ['access content', 'view entity graph', GraphTabAccess::MAP_PERMISSION]);
    $neighborhood = $this->neighborhood($this->article);
    $image = self::nodeId($this->image)->value;
    self::assertNotContains($image, \array_column($neighborhood['nodes'], 'id'));
    self::assertNotContains($image, \array_column($neighborhood['edges'], 'to'));
    self::assertCount(3, $neighborhood['nodes']);
  }

  /**
   * Tests that the neighborhood says how long the neighborhood took to build, the same as the section totals.
   *
   * The time is given unless profiling is off. The connection is given when the store knows the connection name.
   */
  public function testNeighborhoodTime(): void {
    $this->setUpCurrentUser([], self::MAP);
    $neighborhood = $this->neighborhood($this->article);
    self::assertIsNumeric($neighborhood['took']);
    self::assertGreaterThan(0, $neighborhood['took']);
    // The test graph has no connection.
    self::assertNull($neighborhood['connection']);

    $this->graph = new AdapterGraphStore($this->graph->adapter, 'falkordb');
    self::assertSame('falkordb', $this->neighborhood($this->article)['connection']);

    foreach (['totals', 'timings', 'store'] as $profiling) {
      $this->config('graph.settings')->set('profiling', $profiling)->save();
      self::assertIsNumeric($this->neighborhood($this->article)['took'], $profiling);
    }
    $this->config('graph.settings')->set('profiling', 'off')->save();
    self::assertNull($this->neighborhood($this->article)['took']);
  }

  /**
   * The neighborhood is not cached.
   */
  public function testNeighborhoodCache(): void {
    $this->setUpCurrentUser([], self::MAP);
    $response = $this->controller()(self::nodeId($this->article)->value, $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->article)));
    self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    self::assertTrue($response->headers->hasCacheControlDirective('private'));
    self::assertSame('application/json', $response->headers->get('Content-Type'));
  }

  /**
   * The neighborhood of no node is not found.
   */
  public function testNeighborhoodNoNode(): void {
    $this->expectException(NotFoundHttpException::class);
    $this->controller()('drupal:entity:node:99', Preset::defaults());
  }

  /**
   * Tests the defaults as installed.
   *
   * The default preset's layout places the map, with one hop at first and one hop per Expand, soft navigation, and
   * buttons with an icon and text, valid by the schema. A site without the setting has soft navigation. With no preset,
   * the map is shown.
   */
  public function testDefaults(): void {
    self::assertNull($this->preset()->get('map'));
    self::assertTrue(Preset::fromEntity($this->preset())->mapEnabled());
    $this->assertConfigSchemaByName('graph.preset.default');
    self::assertTrue(Preset::defaults()->mapEnabled());
    self::assertSame(['hops' => 1, 'expand' => 1, 'layout' => 'forceatlas2', 'soft-navigation' => TRUE, 'buttons' => ['expand' => ['enabled' => TRUE]]], $this->config('graph.settings')->get('neighborhood'));
    $this->assertConfigSchemaByName('graph.settings');
    $settings = $this->container->get(GraphSettings::class);
    self::assertSame(1, $settings->neighborhoodHops);
    self::assertSame(1, $settings->neighborhoodExpand);
    self::assertTrue($settings->mapExpandEnabled);
    self::assertTrue($settings->mapSoftNavigationEnabled);
    self::assertSame(GraphMapLayout::ForceAtlas2, $settings->mapLayout);

    self::assertSame(GraphButtonStyle::IconText, $settings->buttonStyle);

    $this->config('graph.settings')->clear('neighborhood.layout')->clear('neighborhood.buttons')->clear('neighborhood.soft-navigation')->clear('button-style')->save();
    self::assertTrue($this->container->get(GraphSettings::class)->mapExpandEnabled);
    self::assertTrue($this->container->get(GraphSettings::class)->mapSoftNavigationEnabled);
    self::assertSame(GraphMapLayout::ForceAtlas2, $this->container->get(GraphSettings::class)->mapLayout);
    self::assertSame(GraphButtonStyle::IconText, $this->container->get(GraphSettings::class)->buttonStyle);
    self::assertTrue($this->neighborhoodRouted());
  }

  /**
   * Tests that the settings form saves the hops, kept within the endpoint limit.
   *
   * Saving the hops does not change the container.
   */
  public function testFormHops(): void {
    $subscriber = $this->container->get(GraphRouteSubscriber::class);

    $form_state = $this->submitSettingsForm(['hops' => 3, 'expand' => 2, 'layout' => 'forceatlas2']);
    self::assertSame([], $form_state->getErrors());
    self::assertSame(['hops' => 3, 'expand' => 2, 'layout' => 'forceatlas2', 'soft-navigation' => TRUE, 'buttons' => ['expand' => ['enabled' => TRUE]]], $this->config('graph.settings')->get('neighborhood'));
    self::assertSame($subscriber, $this->container->get(GraphRouteSubscriber::class));
    self::assertFalse($this->containerInvalidated());

    $form_state = $this->submitSettingsForm(['hops' => GraphSettings::NEIGHBORHOOD_MAX_HOPS + 1, 'expand' => 0]);
    self::assertArrayHasKey('neighborhood][hops', $form_state->getErrors());
    self::assertArrayHasKey('neighborhood][expand', $form_state->getErrors());
    self::assertSame(3, $this->savedSettings()->get('neighborhood.hops'));
  }

  /**
   * Tests that taking the map out of the preset layout removes the map.
   *
   * The map endpoint returns not found for the nodes of the preset, whatever the user permissions. With the map placed
   * again, both are back. The endpoint route stays, as the preset belongs to the node.
   */
  public function testDisabled(): void {
    $this->setUpCurrentUser([], self::MAP);

    $form_state = (new FormState())->setValues(['layout' => "used-by | uses\nproperties", 'op' => 'Save']);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->image))->mapEnabled());

    self::assertTrue($this->neighborhoodRouted());
    self::assertNull($this->map($this->image));
    self::assertStringNotContainsString('data-graph-map', $this->html($this->page($this->image)));
    try {
      $this->neighborhood($this->image);
      self::fail('The endpoint answers for a node whose preset layout has no map.');
    }
    catch (NotFoundHttpException) {
    }

    $this->setPreset(['layout' => GraphTabLayout::fromText("map\nused-by | uses")->toConfig()]);
    self::assertNotNull($this->map($this->image));
    self::assertNotEmpty($this->neighborhood($this->image)['nodes']);
  }

  /**
   * Tests taking the map out of the layout however the preset is saved, such as by `drush cset` or a config import, not only the form.
   *
   * The preset read for the request is cleared.
   */
  public function testDisabledConfig(): void {
    self::assertTrue($this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->image))->mapEnabled());
    $this->config('graph.preset.default')->set('layout', [['columns' => [['uses']]]])->save();
    self::assertFalse($this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->image))->mapEnabled());
    self::assertNull($this->map($this->image));
    // The Graph tab still exists.
    self::assertSame('/node/{node}/graph', $this->container->get('router.route_provider')->getRouteByName('entity.node.graph')->getPath());
  }

  /**
   * Sets the test graph, which the tab and the endpoint read.
   *
   * Call again after a change of modules, which rebuilds the container.
   */
  private function useGraph(): void {
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
  }

  /**
   * Gets the map of the Graph tab of an entity, if the tab has a map.
   *
   * @phpstan-impure
   */
  private function map(ContentEntityInterface $entity): ?UiPinto\GraphMap {
    return $this->tab(Bridge\Node\DrupalEntityNode::fromEntity($entity))->map;
  }

  /**
   * Gets the Graph tab of a node.
   *
   * @phpstan-impure
   */
  private function tab(Node\NodeInterface $node): UiPinto\GraphTab {
    $this->useGraph();

    return $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab($node, $this->presetFor($node));
  }

  /**
   * Adds a URL of the site to the graph.
   */
  private function url(string $path): Id\NodeId {
    $node = new Bridge\Node\UrlNode('https://example.com' . $path, 'https://example.com/');
    $this->graph->upsertNode($node->id(), $node->props());

    return $node->id();
  }

  /**
   * Adds an edge to the graph.
   */
  private function link(Id\NodeId $from, Id\NodeId $to, string $relation, ?string $field = NULL): void {
    $this->graph->connect($from, $to, Props\EdgeProps::of(['relation' => $relation, ...($field === NULL ? [] : ['field' => $field]), 'langcode' => 'en', 'default' => TRUE, 'latest' => TRUE]));
  }

  private function controller(): GraphNeighborhoodController {
    $this->useGraph();
    // The controller is a shared service. Removing the instance builds a new controller with the graph from useGraph().
    $this->container->set(GraphNeighborhoodController::class, NULL);

    return $this->container->get('class_resolver')->getInstanceFromDefinition(GraphNeighborhoodController::class);
  }

  /**
   * Gets the neighborhood of the node of an entity, as the endpoint returns the neighborhood.
   *
   * $hops, $uses and $usedBy are the endpoint query values `hops`, `uses` and `used_by`.
   *
   * @phpstan-return Neighborhood
   */
  private function neighborhood(ContentEntityInterface $entity, int $hops = 1, bool $uses = TRUE, bool $usedBy = TRUE): array {
    $content = $this->controller()(self::nodeId($entity)->value, $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($entity)), $hops, $uses, $usedBy)->getContent();
    self::assertIsString($content);
    $data = \json_decode($content, TRUE, flags: \JSON_THROW_ON_ERROR);
    self::assertIsArray($data);

    /** @var Neighborhood $data */
    return $data;
  }

  /**
   * Checks whether the current user can open the endpoint of a node, by node id.
   *
   * @phpstan-impure
   */
  private function endpointAccess(string $id): bool {
    $this->useGraph();

    return Url::fromRoute('graph.neighborhood', ['id' => $id])->access();
  }

  /**
   * Renders a render array, and gets the libraries the render array and the children attach.
   *
   * @phpstan-param array<string, mixed> $build
   *
   * @return array{string, list<string>}
   *   The HTML and the libraries.
   */
  private function rendered(array $build): array {
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $libraries = $build['#attached']['library'] ?? [];

    return [$html, \is_array($libraries) ? \array_values(\array_filter($libraries, 'is_string')) : []];
  }

  /**
   * Submits the settings with the given map values, and the other values unchanged.
   *
   * @param array<string, mixed> $neighborhood
   *   The map values: hops, expand, layout.
   */
  private function submitSettingsForm(array $neighborhood): FormStateInterface {
    $form_state = (new FormState())->setValues(['neighborhood' => $neighborhood]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);

    return $form_state;
  }

  /**
   * Gets the saved graph settings.
   *
   * Validation of the settings form copies the submitted values to the editable
   * config, even when the values are rejected. KernelTestBase::config() returns
   * the same cached editable config, so the immutable config is used instead.
   */
  private function savedSettings(): ImmutableConfig {
    return $this->container->get('config.factory')->get('graph.settings');
  }

  /**
   * Checks whether the map endpoint route exists.
   *
   * @phpstan-impure
   */
  private function neighborhoodRouted(): bool {
    return $this->container->get('router.route_provider')->getRoutesByNames(['graph.neighborhood']) !== [];
  }

  /**
   * Checks whether the kernel was told to rebuild the container on the next request.
   */
  private function containerInvalidated(): bool {
    $kernel = $this->container->get('kernel');

    return (new \ReflectionProperty($kernel, 'containerNeedsRebuild'))->getValue($kernel) === TRUE;
  }

}
