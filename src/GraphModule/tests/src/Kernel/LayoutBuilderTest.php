<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\Settings\PropsSuggestions;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\KernelTests\KernelTestBase;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphEntityCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphPresetTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\preg_replace;

/**
 * Tests a node with a Layout Builder override.
 *
 * The sections are nodes, and each section leads to the inline blocks placed in the section.
 *
 * Node > section > inline block > media > file.
 */
#[CoversClass(Bridge\Source\EntityGraphSource::class)]
#[CoversClass(Bridge\Node\LayoutSectionNode::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class LayoutBuilderTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphPresetTrait;

  use EntityReferenceFieldCreationTrait;
  use GraphEntityCreationTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

  private const ENTITY_TYPES = ['block_content', 'file', 'media', 'node'];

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
    'block',
    'block_content',
    'contextual',
    'layout_discovery',
    'layout_builder',
    'pinto',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('block_content');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('layout_builder', ['inline_block_usage']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'graph']);
    $this->config('graph.settings')->set('default-connection', 'drupal')->save();
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    $this->createMediaType('image', ['id' => 'image', 'label' => 'Image']);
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
  }

  /**
   * Tests path 9: the node, the section, the inline block, the media and the file, with the section data.
   */
  public function testInlineBlocks(): void {
    $image = $this->createImage('hero.jpg');
    $text = $this->createInlineBlock('text');
    $media = $this->createInlineBlock('media', ['field_media' => $image]);
    $page = Node::create([
      'type' => 'layout_page',
      'title' => 'Visitor guide',
      OverridesSectionStorage::FIELD_NAME => [
        self::layoutSection('layout_onecol', ['content' => $text]),
        self::layoutSection('layout_twocol_section', ['second' => $media], 'Hero band'),
      ],
    ]);
    $page->save();

    $this->build(self::ENTITY_TYPES);

    $node = self::nodeId($page);
    $first = Bridge\Node\LayoutSectionNode::for(Bridge\Entity\EntityId::of('node', (string) $page->id()), 0);
    $second = Bridge\Node\LayoutSectionNode::for(Bridge\Entity\EntityId::of('node', (string) $page->id()), 1);
    $file = 'drupal:entity:file:' . $image->get('field_media_image')->target_id;
    self::assertSame(Id\NodeId::list([$node, $second, self::nodeId($media), self::nodeId($image), $file]), $this->path($node, Id\NodeId::of($file)));
    self::assertSame(Id\NodeId::list([$node, $first, self::nodeId($text)]), $this->path($node, self::nodeId($text)));

    $props = $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: $second,
      to: $second,
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [];
    self::assertSame(Bridge\Node\EntityKind::Embedded->value, $props['kind'] ?? NULL);
    self::assertSame(Bridge\Node\LayoutSectionNode::NODE_TYPE, $props['type'] ?? NULL);
    self::assertSame('layout_twocol_section', $props['bundle'] ?? NULL, 'Its layout');
    self::assertSame('Hero band', $props['label'] ?? NULL);
    self::assertSame('node', $props['hostEntityType'] ?? NULL);
    self::assertSame((string) $page->id(), $props['hostEntityId'] ?? NULL);
    self::assertEquals(1, $props['delta'] ?? NULL);

    $edges = $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: $node,
      to: self::nodeId($media),
      maxHops: 2,
    ))->edges ?? [];
    self::assertSame('section', $edges[0]->props['relation'] ?? NULL);
    self::assertSame(OverridesSectionStorage::FIELD_NAME, $edges[0]->props['field'] ?? NULL);
    self::assertSame('component', $edges[1]->props['relation'] ?? NULL);
    self::assertSame('second', $edges[1]->props['region'] ?? NULL, 'The region the block is in');
    self::assertArrayNotHasKey('field', $edges[1]->props->toArray(), 'A section has no fields');
    self::assertSame('*', $edges[1]->props['langcode'] ?? NULL);
  }

  /**
   * Tests a reusable block from the block library placed in a section, by uuid.
   *
   * The section leads to the block, the same as to an inline block. A block placed with the uuid of no block content
   * leads nowhere.
   */
  public function testReusableBlocks(): void {
    $promo = BlockContent::create(['type' => 'text', 'info' => 'Keynote promo', 'reusable' => TRUE]);
    $promo->save();
    $section = self::layoutSection('layout_twocol_section', ['first' => $this->createInlineBlock('text')]);
    foreach (['second' => $promo->uuid(), 'first' => \Drupal::service('uuid')->generate()] as $region => $uuid) {
      $section->appendComponent(new SectionComponent(\Drupal::service('uuid')->generate(), $region, ['id' => 'block_content:' . $uuid, 'label' => 'Promo']));
    }
    $page = Node::create([
      'type' => 'layout_page',
      'title' => 'Schedule',
      OverridesSectionStorage::FIELD_NAME => [$section],
    ]);
    $page->save();

    $this->build(self::ENTITY_TYPES);

    $node = self::nodeId($page);
    $sectionId = Bridge\Node\LayoutSectionNode::for(Bridge\Entity\EntityId::of('node', (string) $page->id()), 0);
    self::assertSame(Id\NodeId::list([$node, $sectionId, self::nodeId($promo)]), $this->path($node, self::nodeId($promo)));
    $edges = $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: $sectionId,
      to: self::nodeId($promo),
      maxHops: 1,
    ))->edges ?? [];
    self::assertSame('second', $edges[0]->props['region'] ?? NULL, 'The region the block is in');
    self::assertSame([$node->value], $edges[0]->props['origins'] ?? NULL, 'Derived from the entity whose layout holds the block');
    self::assertCount(2, $this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: $sectionId,
    )), 'The inline block and the reusable block, and none for the missing block');
  }

  /**
   * Tests that the block of a draft that adds a section is only in preview.
   */
  public function testForwardRevision(): void {
    $text = $this->createInlineBlock('text');
    $page = Node::create([
      'type' => 'layout_page',
      'title' => 'Sponsors',
      OverridesSectionStorage::FIELD_NAME => [self::layoutSection('layout_onecol', ['content' => $text])],
    ]);
    $page->save();

    $draft = $this->container->get('entity_type.manager')->getStorage('node')->createRevision($page, FALSE);
    $media = $this->createInlineBlock('media', ['field_media' => $this->createImage('logo.jpg')]);
    $draft->get(OverridesSectionStorage::FIELD_NAME)->appendItem(['section' => self::layoutSection('layout_onecol', ['content' => $media])]);
    $draft->save();

    $this->build(self::ENTITY_TYPES);

    $node = self::nodeId($page);
    $block = self::nodeId($media);
    self::assertNull($this->path($node, $block), 'Not live');
    self::assertSame(Id\NodeId::list([$node, Bridge\Node\LayoutSectionNode::for(Bridge\Entity\EntityId::of('node', (string) $page->id()), 1), $block]), $this->path($node, $block, TRUE));
    self::assertNotNull($this->path($node, self::nodeId($text)), 'Live');
    self::assertNotNull($this->path($node, self::nodeId($text), TRUE), 'And in preview');
  }

  /**
   * Tests that the Graph tab shows a section on a path by label.
   *
   * A section is a carrier by default. A section that is not a carrier is listed by label and layout, without
   * operations.
   */
  public function testGraphTab(): void {
    $page = $this->visitorGuide();

    $html = $this->tab($page);
    self::assertStringContainsString('Hero band', $html);
    self::assertStringContainsString('hero.jpg', $html);
    self::assertStringNotContainsString('Layout Builder section)', $html);

    $this->setPreset(['used-by-carriers' => [['type' => 'paragraph']], 'uses-carriers' => [['type' => 'paragraph']]]);

    $text = preg_replace('/\s+/', ' ', \strip_tags($this->tab($page)));
    self::assertStringContainsString('Hero band One column (Layout Builder section) Layout', $text);
  }

  /**
   * Tests that a section can be an anchor.
   *
   * The image is used by the section, which stops the search, and not by the page.
   */
  public function testAnchor(): void {
    $image = $this->createImage('hero.jpg');
    $this->visitorGuide($image);
    $this->setPreset(['used-by-anchors' => [['type' => 'node'], ['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE]], 'used-by-reach' => 'full']);

    $text = preg_replace('/\s+/', ' ', \strip_tags($this->tab($image)));
    self::assertStringContainsString('Used by (1)', $text);
    self::assertStringContainsString('Hero band One column (Layout Builder section)', $text);
  }

  /**
   * Tests that the settings offer sections as a type, with the layouts as bundles.
   */
  public function testSettings(): void {
    $facets = \array_filter($this->container->get(PropsSuggestions::class)->suggest('column'), static fn (array $option): bool => $option['group'] === 'facets');
    self::assertContains(['type: ' . Bridge\Node\LayoutSectionNode::NODE_TYPE, 'bundle: layout_twocol_section'], \array_column($facets, 'pairs'));
    // Both searches pass through sections as embedded content, as the module installs.
    $table = $this->container->get('form_builder')->getForm($this->presetForm())['roles']['selectors'];
    $embedded = $table[GraphPresetForm::optionKey(Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value]))];
    self::assertTrue($embedded['used-by-carriers']['#default_value']);
    self::assertTrue($embedded['uses-carriers']['#default_value']);
    self::assertFalse($embedded['uses-anchors']['#default_value']);
  }

  /**
   * Creates a page with one section, Hero band, that contains an inline block of an image.
   *
   * The graph is built and a viewer is logged in.
   */
  private function visitorGuide(?MediaInterface $image = NULL): NodeInterface {
    $page = Node::create([
      'type' => 'layout_page',
      'title' => 'Visitor guide',
      OverridesSectionStorage::FIELD_NAME => [
        self::layoutSection('layout_onecol', ['content' => $this->createInlineBlock('media', ['field_media' => $image ?? $this->createImage('hero.jpg')])], 'Hero band'),
      ],
    ]);
    $page->save();
    $this->build(self::ENTITY_TYPES);
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    // The graph the Graph tab reads the node props from.
    $this->container->set(GraphStoreInterface::class, $this->graph);
    // The first user is uid 1, which bypasses access.
    $this->createUser();
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph']);

    return $page;
  }

  /**
   * Renders the Graph tab of an entity.
   */
  private function tab(ContentEntityInterface $entity): string {
    $build = $this->container->get('class_resolver')->getInstanceFromDefinition(EntityGraphController::class)($entity, $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($entity)));

    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
