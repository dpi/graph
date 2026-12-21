<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphEntityCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Loads a small site into a graph and asks the graph questions.
 *
 * The site has an article with a hero image (media to file), a page of nested paragraphs ending in media, and a French
 * draft of the article that swaps the hero image.
 */
#[CoversClass(Bridge\Source\EntityGraphSource::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityGraphSourceTest extends KernelTestBase {

  use GraphFeaturesTrait;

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
    'entity_reference_revisions',
    'paragraphs',
    'language',
    'content_translation',
    'block_content',
    'dynamic_entity_reference',
    'graph',
    'graph_field_test',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('block_content');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig([
      'field',
      'system',
      'image',
      'file',
      'media',
      'node',
      'filter',
      'language',
      'content_translation',
    ]);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container. The bundle
    // feature is also enabled, as the feature is disabled by default. The test graphs have the bundle of each entity.
    $this->enableFeatures([...Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), Bridge\Source\EventListener\BundleListener::ID]);
    ConfigurableLanguage::createFromLangcode('fr')->save();

    $this->createMediaType('image', ['id' => 'image']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createEntityReferenceField('node', 'article', 'field_hero', 'Hero', 'media');
    $hero = FieldConfig::loadByName('node', 'article', 'field_hero');
    self::assertInstanceOf(FieldConfig::class, $hero);
    $hero->setTranslatable(TRUE)->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'article', TRUE);

    ParagraphsType::create(['id' => 'accordion', 'label' => 'Accordion'])->save();
    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    $this->createParagraphsField('node', 'page', 'field_content');
    $this->createParagraphsField('paragraph', 'accordion', 'field_items');
    $this->createEntityReferenceField('paragraph', 'accordion_item', 'field_image', 'Image', 'media');
    $this->letVisitorsView();
  }

  /**
   * Tests path 4: the hero image of an article, down to the file.
   */
  public function testMediaFile(): void {
    $hero = $this->createImage('hero.jpg');
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'field_hero' => $hero]);
    $article->save();

    $source = $this->build();

    $file = $hero->get('field_media_image')->entity;
    self::assertInstanceOf(File::class, $file);
    $file = self::nodeId($file);
    self::assertSame(
      Id\NodeId::list([self::nodeId($article), self::nodeId($hero), $file]),
      $this->path(self::nodeId($article), Id\NodeId::of($file)),
    );
    self::assertSame(
      ['file' => 1, 'media' => 1, 'node' => 1, 'paragraph' => 0, 'user' => 0],
      $source->counts(),
    );
  }

  /**
   * Tests path 12: nested paragraphs with a media leaf.
   */
  public function testNestedParagraphs(): void {
    $image = $this->createImage('item.jpg');
    $item = Paragraph::create(['type' => 'accordion_item', 'field_image' => $image]);
    $accordion = Paragraph::create(['type' => 'accordion', 'field_items' => [$item]]);
    $page = Node::create(['type' => 'page', 'title' => 'FAQ', 'field_content' => [$accordion]]);
    $page->save();

    $this->build();

    self::assertSame(
      Id\NodeId::list([
        self::nodeId($page),
        self::nodeId($accordion),
        self::nodeId($item),
        self::nodeId($image),
      ]),
      $this->path(self::nodeId($page), self::nodeId($image)),
    );
  }

  /**
   * Tests path 28: a French draft swaps the hero image, so live and preview differ.
   */
  public function testForwardRevision(): void {
    $english = $this->createImage('hero-en.jpg');
    $frenchLive = $this->createImage('hero-fr.jpg');
    $frenchDraft = $this->createImage('hero-fr-draft.jpg');

    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'field_hero' => $english]);
    $article->save();
    $article->addTranslation('fr', ['title' => 'Bonjour', 'field_hero' => $frenchLive])->save();

    // A draft on top of the published revision, which is not the default revision.
    $draft = $this->container->get('entity_type.manager')->getStorage('node')
      ->createRevision($article->getTranslation('fr'), FALSE);
    $draft->set('field_hero', $frenchDraft);
    $draft->save();

    $this->build();
    $node = self::nodeId($article);

    $en = self::nodeId($english);
    $frLive = self::nodeId($frenchLive);
    $frDraft = self::nodeId($frenchDraft);
    self::assertSame(Id\NodeId::list([$node, $en]), $this->path($node, $en, FALSE, 'en'));
    self::assertSame(Id\NodeId::list([$node, $frLive]), $this->path($node, $frLive, FALSE, 'fr'));
    self::assertNull($this->path($node, $frDraft, FALSE, 'fr'), 'Not live');
    self::assertSame(Id\NodeId::list([$node, $frDraft]), $this->path($node, $frDraft, TRUE, 'fr'));
    self::assertNull($this->path($node, $frLive, TRUE, 'fr'), 'Replaced in preview');
    self::assertNull($this->path($node, $frLive, FALSE, 'en'), 'English has its own');

    $props = $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: $node,
      to: $node,
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [];
    self::assertTrue($props['hasFuture'] ?? NULL);
    self::assertTrue($props['published_fr'] ?? NULL);
    self::assertSame(['en', 'fr'], $props['langcodes'] ?? NULL);
  }

  /**
   * Tests that paragraphs, and block content that is not reusable, are marked as embedded.
   */
  public function testEmbedded(): void {
    $item = Paragraph::create(['type' => 'accordion_item']);
    $page = Node::create(['type' => 'page', 'title' => 'FAQ', 'field_content' => [$item]]);
    $page->save();
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic'])->save();
    $reusable = BlockContent::create(['type' => 'basic', 'info' => 'Footer']);
    $reusable->save();
    $inline = BlockContent::create(['type' => 'basic', 'info' => 'Inline', 'reusable' => FALSE]);
    $inline->save();

    $this->build(['block_content', 'node', 'paragraph']);

    $kind = fn ($entity): mixed => ($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: self::nodeId($entity),
      to: self::nodeId($entity),
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [])['kind'] ?? NULL;
    self::assertSame(Bridge\Node\EntityKind::Entity->value, $kind($page));
    self::assertSame(Bridge\Node\EntityKind::Embedded->value, $kind($item));
    self::assertSame(Bridge\Node\EntityKind::Entity->value, $kind($reusable));
    self::assertSame(Bridge\Node\EntityKind::Embedded->value, $kind($inline));
  }

  /**
   * Tests that media and entities embedded in a text field are edges from the entity that embeds them.
   *
   * The edges are per language, by uuid or by id. An embed of a uuid that no entity has is an edge to the node of the
   * missing entity (the `missing-entities` feature). An embed of a config entity is an edge to the config entity node.
   */
  public function testTextEmbeds(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'article', 'field_name' => 'body', 'label' => 'Body', 'translatable' => TRUE])->save();
    $english = $this->createImage('speakers-en.jpg');
    $french = $this->createImage('speakers-fr.jpg');
    $teaser = $this->createImage('teaser.jpg');
    $faq = Node::create(['type' => 'page', 'title' => 'FAQ']);
    $faq->save();
    $about = Node::create(['type' => 'page', 'title' => 'About']);
    $about->save();
    $media = static fn (Media $media): string => \sprintf('<drupal-media data-entity-type="media" data-entity-uuid="%s"></drupal-media>', $media->uuid());
    $article = Node::create([
      'type' => 'article',
      'title' => 'Hello',
      'body' => [
        'value' => $media($english) . \sprintf(
          '<drupal-entity data-entity-type="node" data-entity-uuid="%s" data-entity-embed-display="entity_reference:entity_reference_label"></drupal-entity>'
          . '<drupal-entity data-entity-type="node" data-entity-id="%s" data-view-mode="teaser"></drupal-entity>'
          . '<drupal-entity data-entity-type="node" data-entity-uuid="00000000-0000-4000-8000-000000000000" data-view-mode="teaser"></drupal-entity>'
          . '<drupal-entity data-entity-type="node_type" data-entity-uuid="%s" data-view-mode="full"></drupal-entity>',
          $faq->uuid(),
          $about->id(),
          NodeType::load('page')?->uuid(),
        ) . $media($teaser),
        'format' => 'plain_text',
      ],
    ]);
    $article->save();
    $article->addTranslation('fr', ['title' => 'Bonjour', 'body' => ['value' => $media($french), 'format' => 'plain_text']])->save();

    $this->build(['file', 'media', 'node']);

    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      if ($from === self::nodeId($article)) {
        $props = self::withoutOrigins($props);
        \ksort($props);
        $edges[$to->value] = $props;
      }
    }
    \ksort($edges);
    $edge = static fn (string $langcode): array => ['current' => TRUE, 'field' => 'body', 'langcode' => $langcode, 'references' => ["embed:body:$langcode:current"], 'relation' => Bridge\Source\Edge\Relation::EMBED];
    $expected = [
      self::nodeId($english)->value => $edge('en'),
      self::nodeId($french)->value => $edge('fr'),
      self::nodeId($teaser)->value => $edge('en'),
      self::nodeId($faq)->value => $edge('en'),
      self::nodeId($about)->value => $edge('en'),
      Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('node_type', 'page'))->value => $edge('en'),
      Bridge\Node\MissingEntityNode::for('node', '00000000-0000-4000-8000-000000000000')->value => $edge('en'),
      Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('node_type', 'article'))->value => ['current' => TRUE, 'field' => 'type', 'langcode' => '*', 'references' => ['bundle:type:*:current'], 'relation' => Bridge\Source\Edge\Relation::BUNDLE],
    ];
    \ksort($expected);
    self::assertSame($expected, $edges);
    self::assertSame(Id\NodeId::list([self::nodeId($article), self::nodeId($french)]), $this->path(self::nodeId($article), self::nodeId($french), FALSE, 'fr'));
    self::assertNull($this->path(self::nodeId($article), self::nodeId($english), FALSE, 'fr'), 'French has its own');
  }

  /**
   * Tests that a webform embedded with Entity Embed is a separate node.
   *
   * The webform is a config entity. The edge to the webform node is by uuid or by id, once however often the webform is
   * embedded. A webform that does not exist has neither a node nor an edge.
   */
  public function testTextEmbedsWebform(): void {
    $this->enableModules(['webform']);
    $this->installSchema('webform', ['webform']);
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    $contact = Webform::create(['id' => 'contact', 'title' => 'Contact']);
    $contact->save();
    $feedback = Webform::create(['id' => 'feedback', 'title' => 'Feedback']);
    $feedback->save();
    $embed = static fn (string $attribute, string $value): string => \sprintf('<drupal-entity data-embed-button="embed_webform" data-entity-type="webform" %s="%s" data-entity-embed-display="entity_reference:entity_reference_entity_view"></drupal-entity>', $attribute, $value);
    $page = Node::create([
      'type' => 'page',
      'title' => 'Get in touch',
      'body' => [
        'value' => $embed('data-entity-uuid', (string) $contact->uuid())
          . $embed('data-entity-id', 'contact')
          . $embed('data-entity-id', 'feedback')
          . $embed('data-entity-uuid', '00000000-0000-4000-8000-000000000000')
          . $embed('data-entity-id', 'missing'),
        'format' => 'plain_text',
      ],
    ]);
    $page->save();

    $this->build(['node']);

    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      if ($from === self::nodeId($page)) {
        $props = self::withoutOrigins($props);
        \ksort($props);
        $edges[$to->value] = $props;
      }
    }
    \ksort($edges);
    $edge = ['current' => TRUE, 'field' => 'body', 'langcode' => '*', 'references' => ['embed:body:*:current'], 'relation' => Bridge\Source\Edge\Relation::EMBED];
    self::assertSame([
      'drupal:config:node_type:page' => ['current' => TRUE, 'field' => 'type', 'langcode' => '*', 'references' => ['bundle:type:*:current'], 'relation' => Bridge\Source\Edge\Relation::BUNDLE],
      'drupal:config:webform:contact' => $edge,
      'drupal:config:webform:feedback' => $edge,
    ], $edges);

    $props = \array_diff_key($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of('drupal:config:webform:contact'),
      to: Id\NodeId::of('drupal:config:webform:contact'),
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [], ['id' => TRUE]);
    \ksort($props);
    self::assertSame([
      'entityId' => 'contact',
      'entityType' => 'webform',
      'kind' => 'entity',
      'label' => 'Contact',
      // Derived from the page that embeds the webform.
      'origins' => [self::nodeId($page)->value],
      'present' => TRUE,
      'type' => 'webform',
      'uuid' => $contact->uuid(),
    ], $props);
  }

  /**
   * Tests that entities lead to the bundles.
   *
   * Each bundle that is a config entity (a content type, a media type, a paragraph type) is a node, whether or not any
   * entity has that bundle. Each entity has an edge to the bundle node, by the bundle field, in every language and
   * revision.
   */
  public function testBundles(): void {
    $image = $this->createImage('hero.jpg');
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'field_hero' => $image]);
    $article->save();
    $item = Paragraph::create(['type' => 'accordion_item']);
    $item->save();

    $this->build(['media', 'node', 'paragraph']);

    $bundles = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      // An edge from an entity, not from a display (EntityDisplayConfigTest).
      if (\str_starts_with($from->value, Bridge\Node\DrupalEntityNode::PREFIX) && \str_starts_with($to->value, Bridge\Node\DrupalConfigEntityNode::PREFIX)) {
        $props = self::withoutOrigins($props);
        \ksort($props);
        $bundles[$from->value] = [$to->value, $props];
      }
    }
    \ksort($bundles);
    $edge = static fn (string $to, string $field): array => [$to, ['current' => TRUE, 'field' => $field, 'langcode' => '*', 'references' => ["bundle:$field:*:current"], 'relation' => Bridge\Source\Edge\Relation::BUNDLE]];
    $expected = [
      self::nodeId($article)->value => $edge('drupal:config:node_type:article', 'type'),
      self::nodeId($image)->value => $edge('drupal:config:media_type:image', 'bundle'),
      self::nodeId($item)->value => $edge('drupal:config:paragraphs_type:accordion_item', 'type'),
    ];
    \ksort($expected);
    self::assertSame($expected, $bundles);

    // Every bundle, with the label. The page content type and the accordion paragraph type have no entities.
    $label = fn (string $id): mixed => ($this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of($id),
      to: Id\NodeId::of($id),
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [])['label'] ?? NULL;
    self::assertSame('Article', $label('drupal:config:node_type:article'));
    self::assertSame('Page', $label('drupal:config:node_type:page'));
    self::assertSame('Accordion', $label('drupal:config:paragraphs_type:accordion'));
  }

  /**
   * Tests that a dynamic entity reference is an edge to the target of each item, of the entity type the item names.
   */
  public function testDynamicReferences(): void {
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => 'field_related',
      'type' => 'dynamic_entity_reference',
      'cardinality' => -1,
      'settings' => ['exclude_entity_types' => FALSE, 'entity_type_ids' => ['media', 'node']],
    ])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_related', 'label' => 'Related'])->save();
    $image = $this->createImage('related.jpg');
    $article = Node::create(['type' => 'article', 'title' => 'Hello']);
    $article->save();
    $page = Node::create(['type' => 'page', 'title' => 'FAQ', 'field_related' => [$image, $article]]);
    $page->save();

    $this->build(['file', 'media', 'node']);

    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      if ($from === self::nodeId($page)) {
        $props = self::withoutOrigins($props);
        \ksort($props);
        $edges[$to->value] = $props;
      }
    }
    \ksort($edges);
    $edge = ['current' => TRUE, 'field' => 'field_related', 'langcode' => '*', 'references' => ['reference:field_related:*:current'], 'relation' => Bridge\Source\Edge\Relation::REFERENCE];
    $expected = [self::nodeId($image)->value => $edge, self::nodeId($article)->value => $edge, 'drupal:config:node_type:page' => ['current' => TRUE, 'field' => 'type', 'langcode' => '*', 'references' => ['bundle:type:*:current'], 'relation' => Bridge\Source\Edge\Relation::BUNDLE]];
    \ksort($expected);
    self::assertSame($expected, $edges);
  }

  /**
   * Tests that a field whose item class extends a reference item is an edge to the target of each item.
   *
   * The field type id is not the id of a core field type.
   */
  public function testReferenceItemSubclass(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_attachment', 'type' => 'graph_field_test_attachment'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_attachment', 'label' => 'Attachment'])->save();
    $file = File::create(['uri' => 'public://attachment.txt', 'filename' => 'attachment.txt']);
    $file->save();
    $page = Node::create(['type' => 'page', 'title' => 'FAQ', 'field_attachment' => ['target_id' => $file->id()]]);
    $page->save();

    $this->build(['file', 'node']);

    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      if ($edge->from->id() === self::nodeId($page) && $edge->to->id() === self::nodeId($file)) {
        $props = self::withoutOrigins($edgeProps->toArray());
        \ksort($props);
        $edges[] = $props;
      }
    }
    self::assertSame([
      ['current' => TRUE, 'field' => 'field_attachment', 'langcode' => '*', 'references' => ['reference:field_attachment:*:current'], 'relation' => Bridge\Source\Edge\Relation::REFERENCE],
    ], $edges);
  }

  /**
   * Tests that a content entity type without ids has no entities to load.
   *
   * Entity Embed uses such an entity type as a stand-in for an entity it cannot load.
   */
  public function testNoIds(): void {
    $this->enableModules(['embed', 'entity_embed']);
    self::assertTrue($this->container->get('entity_type.manager')->hasDefinition('entity_embed_fake_entity'));

    self::assertNotContains('entity_embed_fake_entity', $this->container->get(Bridge\Source\EntityGraphSource::class)->entityTypeIds());
  }

  /**
   * Tests that chunks page through the ids, so any chunk size loads the same graph.
   *
   * There are five articles with a hero image each, so five entities of each type. Chunks of 2 end on a short chunk.
   * Chunks of 5 end on a full chunk, which needs one more query to find there are no more ids.
   */
  public function testChunks(): void {
    for ($i = 0; $i < 5; $i++) {
      $page = Node::create(['type' => 'article', 'title' => 'Page ' . $i, 'field_hero' => $this->createImage('hero-' . $i . '.jpg')]);
      $page->save();
    }

    $source = $this->container->get(Bridge\Source\EntityGraphSource::class)->withEntityTypes(['file', 'media', 'node']);
    $load = static function (Bridge\Source\EntityGraphSource $source): array {
      $nodes = [];
      foreach ($source->nodes() as $node => $_) {
        $nodes[] = $node->id();
      }
      $edges = [];
      foreach ($source->edges() as $edge => $edgeProps) {
        [$from, $to] = [$edge->from->id(), $edge->to->id()];
        $edges[] = $from . ' > ' . $to;
      }
      \sort($edges);

      return [$nodes, $edges, $source->counts()];
    };

    $expected = $load($source);
    self::assertSame(['file' => 5, 'media' => 5, 'node' => 5], $expected[2]);
    // The entities, the bundles (the article and page content types and the image media type), the URL of each node at
    // the single base URL of the site, and the front page, with the root URL and the path of the front page
    // (/user/login), in each of the two languages. The URL of a media item is the edit form, as media have no page
    // here, and an anonymous visitor cannot reach the edit form (Visitor). Not the display configuration, as
    // entity-display-config is off by default.
    self::assertCount(28, $expected[0]);
    // Each media to the file, each article to the hero image, each entity to the bundle apart from the files, which
    // have no bundle, each URL to the node, each root URL to the front page, and the front page to the URLs of the path.
    self::assertCount(29, $expected[1]);
    foreach ([1, 2, 5] as $chunk) {
      self::assertSame($expected, $load($source->withChunkSize($chunk)), 'Chunks of ' . $chunk);
    }
  }

  /**
   * Tests that the steps are the entities, a chunk at a time, and add up to the step count.
   *
   * The node count leaves out the reserved users, while the steps include them, as each chunk has them.
   */
  public function testSteps(): void {
    for ($i = 0; $i < 5; $i++) {
      Node::create(['type' => 'article', 'title' => 'Page ' . $i])->save();
    }

    $steps = [];
    $source = $this->container->get(Bridge\Source\EntityGraphSource::class)
      ->withEntityTypes(['node', 'user'])
      ->withChunkSize(2)
      ->withStep(static function (int $step) use (&$steps): void {
        $steps[] = $step;
      });
    self::assertSame('entities', $source->stepUnit());
    $users = (int) $this->container->get('entity_type.manager')->getStorage('user')->getQuery()->accessCheck(FALSE)->count()->execute();
    self::assertSame(5 + $users, $source->stepCount());
    self::assertSame($source->stepCount() - \count(\array_intersect(Bridge\Source\EntityGraphSource::RESERVED_USER_IDS, $this->container->get('entity_type.manager')->getStorage('user')->getQuery()->accessCheck(FALSE)->execute())), $source->nodeCount());

    foreach ($source->nodes() as $_) {
      // Reads the nodes, which takes the steps.
    }
    self::assertSame([2, 2, 1], \array_slice($steps, 0, 3), 'The articles, in chunks of 2');
    self::assertSame($source->stepCount(), \array_sum($steps));
  }

}
