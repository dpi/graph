<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\block\Entity\Block;
use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the block layout and the menus.
 *
 * Blocks are placed in Stark: one of reusable block content, and one of the main menu, with links that lead to pages.
 *
 * The main menu block › main menu › About (to the about page) › Team (a path to the team page, under About).
 * There is an external link at the top, and a static link from a module to the team page. Stark is the front-end theme,
 * and the blocks of Stark are recorded. Of the menus, only the links of the main navigation and the footer are
 * recorded.
 */
#[CoversClass(Bridge\Source\Block\Theme::class)]
#[CoversClass(Bridge\Source\BlockGraphSource::class)]
#[CoversClass(Bridge\Source\MenuGraphSource::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class BlockGraphSourceTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  /**
   * The entity types loaded: the entity types the blocks and menus lead to.
   */
  private const TYPES = ['block_content', 'menu_link_content', 'node'];

  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'link',
    'node',
    'block',
    'block_content',
    'menu_link_content',
    'graph',
  ];

  private Node $about;

  private Node $team;

  private BlockContent $promo;

  private MenuLinkContent $aboutLink;

  private MenuLinkContent $teamLink;

  private MenuLinkContent $external;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('menu_link_content');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'node']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container. The bundle
    // feature is also enabled, as the feature is disabled by default. The test graphs have the bundle of each block,
    // menu link and node.
    $this->enableFeatures([...Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), Bridge\Source\EventListener\BundleListener::ID]);
    $this->container->get('theme_installer')->install(['stark', 'default_admin']);
    $this->config('system.theme')->set('default', 'stark')->set('admin', 'default_admin')->save();
    // The static links of the modules, in the menu tree.
    $this->container->get('plugin.manager.menu.link')->rebuild();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->about = Node::create(['type' => 'page', 'title' => 'About']);
    $this->about->save();
    $this->team = Node::create(['type' => 'page', 'title' => 'Team']);
    $this->team->save();

    BlockContentType::create(['id' => 'promo', 'label' => 'Promo'])->save();
    $this->promo = BlockContent::create(['type' => 'promo', 'info' => 'Keynote promo', 'reusable' => TRUE]);
    $this->promo->save();

    $this->aboutLink = MenuLinkContent::create(['title' => 'About', 'menu_name' => 'main', 'link' => ['uri' => 'entity:node/' . $this->about->id()]]);
    $this->aboutLink->save();
    $this->teamLink = MenuLinkContent::create(['title' => 'Team', 'menu_name' => 'main', 'link' => ['uri' => 'internal:/node/' . $this->team->id()], 'parent' => 'menu_link_content:' . $this->aboutLink->uuid()]);
    $this->teamLink->save();
    $this->external = MenuLinkContent::create(['title' => 'Elsewhere', 'menu_name' => 'main', 'link' => ['uri' => 'https://example.com']]);
    $this->external->save();
    $this->container->get('plugin.manager.menu.link')->addDefinition('graph_test.team', [
      'title' => 'Our team',
      'route_name' => 'entity.node.canonical',
      'route_parameters' => ['node' => $this->team->id()],
      'menu_name' => 'main',
      'provider' => 'graph',
    ]);

    Block::create(['id' => 'stark_promo', 'theme' => 'stark', 'region' => 'sidebar_first', 'plugin' => 'block_content:' . $this->promo->uuid(), 'weight' => 3])->save();
    Block::create(['id' => 'stark_main_menu', 'theme' => 'stark', 'region' => 'primary_menu', 'plugin' => 'system_menu_block:main'])->save();
    Block::create(['id' => 'stark_footer', 'theme' => 'stark', 'region' => 'footer', 'plugin' => 'system_menu_block:footer'])->save();
    // A block of the administration theme. Neither the block nor the menu of the block is recorded.
    Block::create(['id' => 'default_admin_menu', 'theme' => 'default_admin', 'region' => 'content', 'plugin' => 'system_menu_block:admin'])->save();
    $this->letVisitorsView();
  }

  /**
   * Tests that a block of block content leads to the block content, and a menu block leads to pages.
   *
   * The menu block leads down the menu tree to the pages the links point to.
   */
  public function testBlockEdges(): void {
    $this->build(self::TYPES);

    self::assertSame(Id\NodeId::list(['drupal:config:block:stark_promo', self::nodeId($this->promo)]), $this->path(Id\NodeId::of('drupal:config:block:stark_promo'), self::nodeId($this->promo)));
    self::assertSame(
      Id\NodeId::list([
        'drupal:config:block:stark_main_menu',
        'drupal:config:menu:main',
        self::nodeId($this->aboutLink),
        self::nodeId($this->teamLink),
      ]),
      $this->path(Id\NodeId::of('drupal:config:block:stark_main_menu'), self::nodeId($this->teamLink)),
    );
    self::assertSame(
      Id\NodeId::list([
        'drupal:config:block:stark_main_menu',
        'drupal:config:menu:main',
        self::nodeId($this->aboutLink),
        self::nodeId($this->about),
      ]),
      $this->path(Id\NodeId::of('drupal:config:block:stark_main_menu'), self::nodeId($this->about)),
    );

    $edge = static fn (string $relation, ?string $field = NULL): array => [
      'default' => TRUE,
      ...($field === NULL ? [] : ['field' => $field]),
      'langcode' => '*',
      'latest' => TRUE,
      'references' => ["$relation:$field:*:default+latest"],
      'relation' => $relation,
    ];
    // The menu leads where each link leads. The link field of the link to another site also leads to the link as
    // written (VerbatimLinkNode).
    $expected = [
      'drupal:config:block:stark_footer > drupal:config:menu:footer' => $edge(Bridge\Source\Edge\Relation::BLOCK_PLUGIN),
      'drupal:config:block:stark_main_menu > drupal:config:menu:main' => $edge(Bridge\Source\Edge\Relation::BLOCK_PLUGIN),
      'drupal:config:block:stark_promo > ' . self::nodeId($this->promo) => $edge(Bridge\Source\Edge\Relation::BLOCK_PLUGIN),
      'drupal:config:menu:main > ' . self::nodeId($this->aboutLink) => $edge(Bridge\Source\Edge\Relation::MENU_LINK),
      'drupal:config:menu:main > ' . self::nodeId($this->external) => $edge(Bridge\Source\Edge\Relation::MENU_LINK),
      'drupal:config:menu:main > drupal:menu-link:graph_test.team' => $edge(Bridge\Source\Edge\Relation::MENU_LINK),
      self::nodeId($this->aboutLink) . ' > ' . self::nodeId($this->teamLink) => $edge(Bridge\Source\Edge\Relation::CHILD_LINK),
      self::nodeId($this->aboutLink) . ' > ' . self::nodeId($this->about) => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
      self::nodeId($this->aboutLink) . ' > ' . Bridge\Node\UrlNode::for('http://localhost/node/' . $this->about->id()) => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
      self::nodeId($this->teamLink) . ' > ' . self::nodeId($this->team) => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
      self::nodeId($this->teamLink) . ' > ' . Bridge\Node\UrlNode::for('http://localhost/node/' . $this->team->id()) => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
      self::nodeId($this->external) . ' > ' . Source\Remote\RemoteNode::of((new Source\Remote\RemoteUrls())->resource('https://example.com') ?? throw new \LogicException())->id() => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
      self::nodeId($this->external) . ' > ' . Bridge\Node\VerbatimLinkNode::for('https://example.com') => $edge(Bridge\Source\Edge\Relation::LINK, Bridge\Source\MenuGraphSource::LINK_FIELD),
    ];
    \ksort($expected);
    self::assertSame($expected, $this->edgesOf(['drupal:config:block:', 'drupal:config:menu:main', 'drupal:entity:menu_link_content:']));
  }

  /**
   * Tests that a block is a node, and each menu is a node.
   *
   * The block node has where the block is placed and what the block places. A menu is a node whether a block places the
   * menu or not.
   */
  public function testBlockNodes(): void {
    $this->build(self::TYPES);

    $props = $this->props('drupal:config:block:stark_promo');
    self::assertSame('block', $props['type']);
    self::assertSame('stark', $props['theme']);
    self::assertSame('sidebar_first', $props['region']);
    self::assertSame('block_content:' . $this->promo->uuid(), $props['plugin']);
    self::assertSame(3, $props['weight']);
    self::assertSame('Main navigation', $this->props('drupal:config:menu:main')['label']);
    self::assertSame('Footer', $this->props('drupal:config:menu:footer')['label']);
  }

  /**
   * Tests that only the blocks of the front-end theme, and the links of the main navigation and the footer, are loaded.
   *
   * The other menus are nodes only when a block places them, without the links.
   */
  public function testFrontEndTheme(): void {
    Block::create(['id' => 'stark_tools', 'theme' => 'stark', 'region' => 'sidebar_second', 'plugin' => 'system_menu_block:tools'])->save();
    $this->build(self::TYPES);

    $ids = [];
    foreach ($this->graph->nodes() as $node => $props) {
      // Config entities, apart from the displays and the display modes (EntityDisplayConfigTest).
      if (\str_starts_with($node->id()->value, 'drupal:config:') && !\str_starts_with($node->id()->value, 'drupal:config:entity_')) {
        $ids[] = $node->id()->value;
      }
    }
    \sort($ids);
    self::assertSame([
      'drupal:config:block:stark_footer',
      'drupal:config:block:stark_main_menu',
      'drupal:config:block:stark_promo',
      'drupal:config:block:stark_tools',
      'drupal:config:block_content_type:promo',
      'drupal:config:menu:footer',
      'drupal:config:menu:main',
      'drupal:config:menu:tools',
      'drupal:config:node_type:page',
    ], $ids, 'The tools menu is the block source\'s');
    self::assertNull($this->props('drupal:menu-link:user.page')['type'] ?? NULL, 'Not in the main navigation');
  }

  /**
   * Tests that a static link from a module, which is not an entity, is a separate node in the menu tree.
   *
   * The link leads to the page of the link route.
   */
  public function testStaticLink(): void {
    $this->build(self::TYPES);

    self::assertSame(
      Id\NodeId::list(['drupal:config:menu:main', 'drupal:menu-link:graph_test.team', self::nodeId($this->team)]),
      $this->path(Id\NodeId::of('drupal:config:menu:main'), self::nodeId($this->team)),
    );
    $props = $this->props('drupal:menu-link:graph_test.team');
    self::assertSame(Bridge\Node\MenuLinkNode::NODE_TYPE, $props['type']);
    self::assertSame('graph', $props['provider']);
    self::assertArrayNotHasKey('bundle', $props, 'A menu link has no bundle');
    self::assertSame('Our team', $props['label']);
    self::assertSame('main', $props['menu']);
  }

  /**
   * Tests that a disabled link is not in the menu tree.
   */
  public function testDisabledLink(): void {
    $this->teamLink->set('enabled', FALSE)->save();
    $this->build(self::TYPES);

    self::assertNotNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: self::nodeId($this->aboutLink),
    )));
    self::assertNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: self::nodeId($this->teamLink),
    )));
  }

  /**
   * Tests that the links under a disabled link are skipped with the disabled link, as Drupal hides those links too.
   */
  public function testDisabledLinkChildren(): void {
    $this->aboutLink->set('enabled', FALSE)->save();
    $this->build(self::TYPES);

    self::assertNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: self::nodeId($this->aboutLink),
    )));
    self::assertNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: self::nodeId($this->teamLink),
    )));
    self::assertNotNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: self::nodeId($this->external),
    )));
  }

  /**
   * Tests that a disabled block is not in the graph, and has no edges.
   */
  public function testDisabledBlock(): void {
    Block::load('stark_promo')?->disable()->save();
    $this->build(self::TYPES);

    self::assertSame([], $this->props('drupal:config:block:stark_promo'));
    self::assertNull($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Bridge\Node\ThemeRegionNode::of('stark', 'sidebar_first')->id(),
      to: self::nodeId($this->promo),
    )));
  }

  /**
   * Tests that each region of the theme is a node, with an edge to each block in the region.
   *
   * A region is a node whether or not the region has a block. Used by of a block content reaches the region.
   */
  public function testRegions(): void {
    $this->build(self::TYPES);

    self::assertSame(
      Id\NodeId::list(['drupal:region:stark:sidebar_first', 'drupal:config:block:stark_promo', self::nodeId($this->promo)]),
      $this->path(Id\NodeId::of('drupal:region:stark:sidebar_first'), self::nodeId($this->promo)),
    );
    $props = $this->props('drupal:region:stark:sidebar_first');
    self::assertSame(Bridge\Node\ThemeRegionNode::NODE_TYPE, $props['type']);
    self::assertArrayNotHasKey('bundle', $props, 'A region has no bundle');
    self::assertSame('stark', $props['theme']);
    self::assertSame('sidebar_first', $props['region']);
    self::assertSame('Left sidebar', $props['label']);
    self::assertSame(['default' => TRUE, 'langcode' => '*', 'latest' => TRUE, 'references' => ['block::*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::BLOCK], $this->edgesOf(['drupal:region:stark:primary_menu'])['drupal:region:stark:primary_menu > drupal:config:block:stark_main_menu']);
    // Empty, but a region of the theme. The regions of the administration theme are not nodes.
    self::assertSame('Highlighted', $this->props('drupal:region:stark:highlighted')['label']);
    self::assertSame([], $this->props('drupal:region:default_admin:content'));
  }

  /**
   * Tests that a link with a deleted parent hangs off the menu.
   */
  public function testDeletedParent(): void {
    $this->teamLink->set('parent', 'menu_link_content:00000000-0000-0000-0000-000000000000')->save();
    $this->build(self::TYPES);

    self::assertSame(
      Id\NodeId::list(['drupal:config:menu:main', self::nodeId($this->teamLink)]),
      $this->path(Id\NodeId::of('drupal:config:menu:main'), self::nodeId($this->teamLink)),
    );
  }

  /**
   * Tests the menu source and the block source separately.
   *
   * The menu source has the menus, the links, and the entities the links are and lead to. Each entity has the props
   * from the id, without `present`. The entity source gives the remaining props. The block source has the blocks, the
   * menus the blocks place, and the block content, the same as the menu source has an entity. The site graph has each
   * menu once.
   */
  public function testSeparateSources(): void {
    $menuSource = $this->container->get(Bridge\Source\MenuGraphSource::class);
    $menuGraph = $this->newGraph();
    Source\GraphSourceLoader::load($menuSource, $menuGraph);
    self::assertSame(Id\NodeId::list(['drupal:config:menu:main', 'drupal:menu-link:graph_test.team']), $menuGraph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:menu:main'),
      to: Id\NodeId::of('drupal:menu-link:graph_test.team'),
    ))?->ids());
    $menuIds = [];
    foreach ($menuGraph->nodes() as $node => $props) {
      $menuIds[] = $node->id();
    }
    self::assertContains(self::nodeId($this->aboutLink), $menuIds, 'A content link\'s node');
    self::assertSame(
      ['entityId' => (string) $this->aboutLink->id(), 'entityType' => 'menu_link_content', 'type' => 'menu_link_content'],
      self::sorted(self::withoutOrigins($menuGraph->loadNode(self::nodeId($this->aboutLink))?->props->toArray() ?? [])),
    );
    self::assertSame(Id\NodeId::list([self::nodeId($this->aboutLink), self::nodeId($this->about)]), $menuGraph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: self::nodeId($this->aboutLink),
      to: self::nodeId($this->about),
    ))?->ids());
    self::assertSame(
      ['entityId' => (string) $this->about->id(), 'entityType' => 'node', 'type' => 'node'],
      self::sorted(self::withoutOrigins($menuGraph->loadNode(self::nodeId($this->about))?->props->toArray() ?? [])),
      'Not `present`: the entity source says the entity exists',
    );

    $blocks = $this->container->get(Bridge\Source\BlockGraphSource::class);
    $ids = [];
    foreach ($blocks->nodes() as $node => $props) {
      if (!$node instanceof Bridge\Node\ThemeRegionNode) {
        $ids[] = $node->id()->value;
      }
    }
    \sort($ids);
    self::assertSame(['drupal:config:block:stark_footer', 'drupal:config:block:stark_main_menu', 'drupal:config:block:stark_promo', 'drupal:config:menu:footer', 'drupal:config:menu:main', self::nodeId($this->promo)->value], $ids);
    $edges = [];
    foreach ($blocks->edges() as $edge => $props) {
      if ($props['relation'] === Bridge\Source\Edge\Relation::BLOCK_PLUGIN) {
        $edges[] = [$edge->from->id()->value, $edge->to->id()->value];
      }
    }
    \sort($edges);
    self::assertSame([['drupal:config:block:stark_footer', 'drupal:config:menu:footer'], ['drupal:config:block:stark_main_menu', 'drupal:config:menu:main'], ['drupal:config:block:stark_promo', self::nodeId($this->promo)->value]], $edges);

    $graph = $this->newGraph();
    Source\GraphSourceLoader::load($blocks, $graph);
    self::assertSame(Id\NodeId::list(['drupal:config:block:stark_main_menu', 'drupal:config:menu:main']), $graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:block:stark_main_menu'),
      to: Id\NodeId::of('drupal:config:menu:main'),
    ))?->ids());

    // The site graph has each menu once, derived from each block that places the menu. The main navigation and the
    // footer, which the menu source reads, are also derived from the menu itself.
    $this->build(self::TYPES);
    $menus = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Bridge\Node\DrupalConfigEntityNode && $node->drupalEntity->entityTypeId === 'menu') {
        $menus[$node->id()->value] = Id\NodeId::values(...Sync\Origins::of($props) ?? []);
      }
    }
    \ksort($menus);
    self::assertSame([
      'drupal:config:menu:footer' => ['drupal:config:block:stark_footer', 'drupal:config:menu:footer'],
      'drupal:config:menu:main' => ['drupal:config:block:stark_main_menu', 'drupal:config:menu:main'],
    ], \array_intersect_key($menus, \array_flip(['drupal:config:menu:footer', 'drupal:config:menu:main'])));
  }

  /**
   * Tests that every menu link leads to the link URL, the same as Drupal renders the link.
   *
   * The URL is the path of a route at the site URL, a static link from a module too, the front page, or a typed path
   * that no route has.
   */
  public function testMenuLinkUrls(): void {
    $front = MenuLinkContent::create(['title' => 'Home', 'menu_name' => 'main', 'link' => ['uri' => 'route:<front>']]);
    $front->save();
    $contact = MenuLinkContent::create(['title' => 'Contact', 'menu_name' => 'main', 'link' => ['uri' => 'internal:/contact']]);
    $contact->save();
    $nowhere = MenuLinkContent::create(['title' => 'Heading', 'menu_name' => 'main', 'link' => ['uri' => 'route:<nolink>']]);
    $nowhere->save();

    $this->build(self::TYPES);

    $team = Bridge\Node\UrlNode::for('http://localhost/node/' . $this->team->id());
    $edges = $this->edgesOf(['drupal:menu-link:', self::nodeId($front), self::nodeId($contact), self::nodeId($nowhere)]);
    $link = ['default' => TRUE, 'field' => 'link', 'langcode' => '*', 'latest' => TRUE, 'references' => ['link:link:*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::LINK];
    self::assertSame(['default' => TRUE, 'langcode' => '*', 'latest' => TRUE, 'references' => ['link::*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::LINK], $edges['drupal:menu-link:graph_test.team > ' . $team] ?? NULL, "A module's link, which no field holds");
    self::assertSame($link, $edges[self::nodeId($front) . ' > ' . Bridge\Node\FrontNode::ID] ?? NULL);
    self::assertSame($link, $edges[self::nodeId($contact) . ' > ' . Bridge\Node\UrlNode::for('http://localhost/contact')] ?? NULL);
    self::assertSame([], \array_filter(\array_keys($edges), static fn (string $edge): bool => \str_starts_with($edge, self::nodeId($nowhere)->value)), '<nolink> leads nowhere');
    // The URL leads on to the page.
    self::assertSame(Id\NodeId::list([$team, self::nodeId($this->team)]), $this->path($team, self::nodeId($this->team)));
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  private function props(string $id): array {
    return $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of($id),
      to: Id\NodeId::of($id),
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [];
  }

  /**
   * @param list<\Dpi\Graph\Id\NodeId|string> $prefixes
   *   The node ids, or the starts of the node ids, of the edge ends.
   *
   * @return array<string, array<string, mixed>>
   *   The edges from those nodes, keyed "from > to", sorted.
   */
  private function edgesOf(array $prefixes): array {
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      foreach ($prefixes as $prefix) {
        if (\str_starts_with($from->value, (string) $prefix)) {
          \ksort($props);
          $edges["{$from} > {$to}"] = self::withoutOrigins($props);
        }
      }
    }
    \ksort($edges);

    return $edges;
  }

  /**
   * Sorts props by name.
   *
   * @phpstan-param array<string, mixed> $props
   *
   * @return array<string, mixed>
   *   The props, sorted by name.
   */
  private static function sorted(array $props): array {
    \ksort($props);
    return $props;
  }

}
