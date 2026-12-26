<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm\FewestHops\FewestHops;
use Dpi\Graph\Algorithm\FewestHops\FewestHopsQuery;
use Dpi\Graph\Algorithm\Neighbours\Neighbours;
use Dpi\Graph\Algorithm\Neighbours\NeighboursQuery;
use Dpi\Graph\Bridge\Drupal\Revision\RevisionStates;
use Dpi\Graph\Bridge\Drupal\Source\EntityGraphSource;
use Dpi\Graph\Bridge\Drupal\Source\EntitySettings;
use Dpi\Graph\Edge\Edge;
use Dpi\Graph\Filter\Condition;
use Dpi\Graph\Filter\PathFilter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Node\Nodes;
use Dpi\Graph\Source\GraphSourceLoader;
use Drupal\block_content\BlockContentInterface;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\field\Entity\FieldConfig;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Field\LayoutSectionItemList;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphEntityCreationTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;

/**
 * Provides a site with a live `site` graph, to compare with a seed.
 *
 * The `site` graph is kept up to date as content is saved. The site has a page that references an article, has an
 * alias, and has nested paragraphs ending in an image. A test changes the content, for example copies the page, and
 * compares the graph with a seed of the site (assertMatchesSeed()).
 *
 * The page and the paragraphs are translatable. Pages can be moderated (moderate()). A layout page has Layout Builder
 * sections of inline blocks (layoutPage()). The `site` graph is seeded before the content is created, so the graph
 * has the nodes a sync does not change (bundles, the front page).
 */
abstract class LiveGraphTestBase extends KernelTestBase {

  use ContentModerationTestTrait;
  use EntityReferenceFieldCreationTrait;
  use GraphEntityCreationTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'path',
    'path_alias',
    'entity_reference_revisions',
    'paragraphs',
    'language',
    'content_translation',
    'workflows',
    'content_moderation',
    'block',
    'block_content',
    'contextual',
    'layout_discovery',
    'layout_builder',
    'graph',
  ];

  /**
   * The `site` graph, kept up to date as content is saved, in the Drupal database.
   */
  protected AdapterGraphStore $live;

  /**
   * The article the page references.
   */
  protected NodeInterface $article;

  /**
   * The page, with nested paragraphs.
   */
  protected NodeInterface $page;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Read by GraphServiceProvider::process(), which runs after this.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'language', 'content_translation', 'content_moderation']);
    ConfigurableLanguage::createFromLangcode('fr')->save();

    $this->createMediaType('image', ['id' => 'image']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createEntityReferenceField('node', 'page', 'field_related', 'Related', 'node');
    ParagraphsType::create(['id' => 'accordion', 'label' => 'Accordion'])->save();
    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    $this->createParagraphsField('node', 'page', 'field_content');
    $this->createParagraphsField('paragraph', 'accordion', 'field_items');
    $this->createEntityReferenceField('paragraph', 'accordion_item', 'field_image', 'Image', 'media');
    // The page and the paragraphs are translatable, the same as on a site that translates paragraphs. The paragraphs
    // fields are not translatable, so each translation has the same paragraphs, and each paragraph has the
    // translations.
    foreach ([['node', 'page', 'field_content'], ['paragraph', 'accordion', 'field_items'], ['paragraph', 'accordion_item', 'field_image']] as [$entityTypeId, $bundle, $field]) {
      $config = FieldConfig::loadByName($entityTypeId, $bundle, $field);
      self::assertInstanceOf(FieldConfig::class, $config);
      $config->setTranslatable(FALSE)->save();
      $this->container->get('content_translation.manager')->setEnabled($entityTypeId, $bundle, TRUE);
    }

    // A page laid out with Layout Builder, with sections that contain inline blocks.
    BlockContentType::create(['id' => 'text', 'label' => 'Text'])->save();
    BlockContentType::create(['id' => 'media', 'label' => 'Media'])->save();
    $this->createEntityReferenceField('block_content', 'media', 'field_media', 'Media', 'media');
    NodeType::create(['type' => 'layout_page', 'name' => 'Layout page'])->save();
    LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'layout_page',
      'mode' => 'default',
      'status' => TRUE,
    ])->enableLayoutBuilder()->setOverridable()->save();
    $this->letVisitorsView();

    $site = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'updates' => GraphUpdates::Live->value]);
    // The graph records every revision state, past revisions included, so the tests can read each state.
    $this->container->get(GraphSourceSettings::class)->set($site, EntityGraphSource::class, new EntitySettings(revisions: RevisionStates::all()));
    $site->setSources($this->container->get(GraphSources::class)->own())->save();
    // The graph enables the features enabled by default, in the rebuilt container.
    $this->container->get('kernel')->rebuildContainer();
    $live = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $live);
    $this->live = $live;
    $this->live->ensureSchema();
    // With the features, so the graph has the bundles and the front page.
    $this->seed($this->live);

    $this->article = Node::create(['type' => 'article', 'title' => 'Article']);
    $this->article->save();
    $item = Paragraph::create(['type' => 'accordion_item', 'field_image' => $this->createImage('hero.jpg')]);
    $accordion = Paragraph::create(['type' => 'accordion', 'field_items' => [$item]]);
    $this->page = Node::create([
      'type' => 'page',
      'title' => 'Page',
      'path' => ['alias' => '/page'],
      'field_related' => $this->article,
      'field_content' => [$accordion],
    ]);
    $this->page->save();
  }

  protected function tearDown(): void {
    $this->live->drop();
    parent::tearDown();
  }

  /**
   * Asserts that the live graph is the same as a seed of the site now.
   */
  protected function assertMatchesSeed(): void {
    $graph = $this->newGraph();
    $this->seed($graph);
    self::assertSame(self::data($graph), self::data($this->live));
  }

  /**
   * Asserts that a copy of the page is in the live graph with separate paragraphs.
   *
   * The paragraphs of the copy, the nested paragraph too, lead to the same image. The copy has no alias. The page is
   * unchanged.
   */
  protected function assertCopy(NodeInterface $copy): void {
    self::assertNotSame($this->page->id(), $copy->id());
    self::assertSame($copy->label(), $this->live->loadNode(self::nodeId($copy))?->props->get('label'));

    $accordion = $copy->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $original = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $original);
    self::assertNotSame($original->id(), $accordion->id(), 'The copy has paragraphs of its own');
    self::assertContains(self::nodeId($accordion), $this->targets($copy));
    self::assertNotContains(self::nodeId($original), $this->targets($copy));
    self::assertContains(self::nodeId($original), $this->targets($this->page));
    self::assertContains(self::nodeId($this->article), $this->targets($this->page));

    // The page keeps the alias. The copy has no alias.
    $aliases = $this->container->get(AliasManagerInterface::class);
    self::assertSame('/page', $aliases->getAliasByPath('/node/' . $this->page->id()));
    self::assertSame('/node/' . $copy->id(), $aliases->getAliasByPath('/node/' . $copy->id()));

    // Down to the image, through the paragraphs of the copy.
    $image = Media::load(1);
    self::assertInstanceOf(Media::class, $image);
    $item = $accordion->get('field_items')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $item);
    self::assertNotSame($original->get('field_items')->entity?->id(), $item->id(), 'The nested paragraph too');
    self::assertSame(
      NodeId::list([self::nodeId($copy), self::nodeId($accordion), self::nodeId($item), self::nodeId($image)]),
      $this->live->algorithm(FewestHops::class)->find(new FewestHopsQuery(
        from: self::nodeId($copy),
        to: self::nodeId($image),
        maxHops: 10,
        // A copy that was never published, such as the copy of a moderated page, is future.
        filter: new PathFilter([Condition::eq($copy->isPublished() ? 'current' : 'future', TRUE)]),
      ))?->ids(),
    );
  }

  /**
   * Moderates pages with the editorial workflow, and publishes the page.
   */
  protected function moderate(): void {
    $this->addEntityTypeAndBundleToWorkflow($this->createEditorialWorkflow(), 'node', 'page');
    $this->page = $this->reload($this->page);
    $this->page->set('moderation_state', 'published')->save();
  }

  /**
   * Creates a draft of the moderated page that adds a paragraph.
   *
   * The published revision of the page stays without the paragraph.
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The paragraph of the draft.
   */
  protected function draftWithParagraph(): ParagraphInterface {
    $paragraph = Paragraph::create(['type' => 'accordion_item']);
    $draft = $this->reload($this->page);
    $draft->get('field_content')->appendItem($paragraph);
    $draft->set('moderation_state', 'draft')->save();
    $this->page = $this->reload($this->page);
    return $paragraph;
  }

  /**
   * Translates the page and the paragraphs into French.
   */
  protected function translate(): void {
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $item = $accordion->get('field_items')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $item);
    $item->addTranslation('fr')->save();
    $accordion->addTranslation('fr')->save();
    $this->page->addTranslation('fr', ['title' => 'Page FR'])->save();
  }

  /**
   * Creates a layout page with two sections, each with an inline block: text, and media of an image.
   *
   * The blocks have no row in the `inline_block_usage` table of Layout Builder.
   */
  protected function layoutPage(): NodeInterface {
    $blocks = [$this->createInlineBlock('text'), $this->createInlineBlock('media', ['field_media' => $this->createImage('band.jpg')])];
    $page = Node::create(['type' => 'layout_page', 'title' => 'Laid out']);
    $page->save();
    $page->set(OverridesSectionStorage::FIELD_NAME, [
      self::layoutSection('layout_onecol', ['content' => $blocks[0]]),
      self::layoutSection('layout_onecol', ['content' => $blocks[1]]),
    ]);
    $page->save();
    return $page;
  }

  /**
   * Gets the ids of the inline blocks in the layout of an entity, as saved.
   *
   * @phpstan-return list<int|string>
   */
  protected function inlineBlocks(NodeInterface $entity): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('block_content');
    $ids = [];
    $layout = $this->reload($entity)->get(OverridesSectionStorage::FIELD_NAME);
    self::assertInstanceOf(LayoutSectionItemList::class, $layout);
    foreach ($layout->getSections() as $section) {
      foreach ($section->getComponents() as $component) {
        $plugin = $component->getPlugin();
        self::assertInstanceOf(ConfigurableInterface::class, $plugin);
        $block = $storage->loadRevision($plugin->getConfiguration()['block_revision_id'] ?? 0);
        self::assertInstanceOf(BlockContentInterface::class, $block);
        $id = $block->id();
        self::assertNotNull($id);
        $ids[] = $id;
      }
    }
    return $ids;
  }

  /**
   * Checks whether the live graph has a path from an entity to a block content, following default revisions.
   */
  protected function leadsToBlock(NodeInterface $entity, int|string $block): bool {
    return $this->live->algorithm(FewestHops::class)->find(new FewestHopsQuery(
      from: self::nodeId($entity),
      to: NodeId::of('drupal:entity:block_content:' . $block),
      maxHops: 3,
      filter: new PathFilter([Condition::eq('current', TRUE)]),
    )) !== NULL;
  }

  /**
   * Deletes the paragraphs Entity Reference Revisions queued for deletion after the host was deleted.
   */
  protected function purgeOrphans(): void {
    $queue = $this->container->get('queue')->get('entity_reference_revisions_orphan_purger');
    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('entity_reference_revisions_orphan_purger');
    while (($claimed = $queue->claimItem()) instanceof \stdClass) {
      $worker->processItem($claimed->data);
      $queue->deleteItem($claimed);
    }
  }

  /**
   * Asserts that a deleted copy is removed with the URL, and the page is unchanged.
   *
   * Entity Reference Revisions deletes the paragraphs of the copy later, from a queue. Until then, each paragraph is an
   * orphan, labelled as such ("Orphaned Accordion: …"). The paragraphs are synced as the copy is deleted, though the
   * copy is no longer there to find the paragraphs from.
   */
  protected function assertDeletedCopy(NodeInterface $copy): void {
    $accordion = $copy->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $item = $accordion->get('field_items')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $item);

    $copy->delete();

    self::assertNull($this->live->loadNode(self::nodeId($copy)));
    self::assertNotNull($this->live->loadNode(self::nodeId($this->page)));
    $label = $this->live->loadNode(self::nodeId($accordion))?->props->get('label');
    self::assertIsString($label);
    self::assertStringStartsWith('Orphaned', $label);
    $this->assertMatchesSeed();

    $this->purgeOrphans();
    self::assertNull(Paragraph::load($accordion->id()));
    foreach ([$accordion, $item] as $entity) {
      self::assertNull($this->live->loadNode(self::nodeId($entity)));
    }
    $this->assertMatchesSeed();
  }

  /**
   * Gets the nodes the node of an entity has edges to, in the live graph.
   *
   * @phpstan-return list<\Dpi\Graph\Id\NodeId>
   */
  protected function targets(NodeInterface $entity): array {
    return \array_map(static fn (Edge $edge): NodeId => $edge->to->id(), $this->live->algorithm(Neighbours::class)->find(new NeighboursQuery(
      ids: self::nodeId($entity),
    ))->ids());
  }

  /**
   * Loads a node again from storage: the default revision, with the fields the bundle has now.
   */
  protected function reload(NodeInterface $entity): NodeInterface {
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $reloaded = Node::load($entity->id());
    self::assertInstanceOf(NodeInterface::class, $reloaded);
    return $reloaded;
  }

  /**
   * Loads the module sources into a graph, the same as a seed of the `site` graph.
   *
   * The entities are loaded with the entity settings of the `site` graph.
   */
  private function seed(GraphStoreInterface $graph): void {
    $site = Graph::load('site');
    self::assertInstanceOf(Graph::class, $site);
    $settings = $this->container->get(GraphSourceSettings::class)->of($site, EntityGraphSource::class);
    foreach (GraphSources::OWN as $class) {
      $source = $this->container->get($class);
      GraphSourceLoader::load($source instanceof EntityGraphSource ? $source->withEntitySettings($settings) : $source, $graph);
    }
  }

  /**
   * Gets the nodes and edges of a graph as data, in order.
   *
   * Stores return nodes and edges in no particular order.
   *
   * @return array{nodes: array<string, array<string, mixed>>, edges: array<string, array<string, mixed>>}
   *   The nodes keyed by id and the edges keyed "from > to", each with the props in order.
   */
  private static function data(GraphStoreInterface $graph): array {
    $nodes = Nodes::of($graph->nodes())->toArray();
    foreach ($nodes as &$props) {
      \ksort($props);
    }
    unset($props);
    \ksort($nodes);
    $edges = [];
    foreach ($graph->edges() as $edge => $props) {
      $props = $props->toArray();
      \ksort($props);
      $edges[$edge->from->id()->value . ' > ' . $edge->to->id()->value] = $props;
    }
    \ksort($edges);
    return ['nodes' => $nodes, 'edges' => $edges];
  }

}
