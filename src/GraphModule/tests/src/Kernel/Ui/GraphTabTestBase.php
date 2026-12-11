<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Link;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Ui\Redirect\EntityGraphNodeRedirect;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphEntityCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphPresetTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use function Safe\preg_replace;

/**
 * Provides the Graph tabs of an image and a page, for GraphTab*Test.
 *
 * The page uses the image through nested paragraphs. An article uses the image directly. Another article only
 * references that article, so the second article does not use the image.
 *
 * The base class provides the content and the helpers that read the tab. The tests are split by subject, so the test
 * classes run in parallel.
 */
abstract class GraphTabTestBase extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphPresetTrait;

  use EntityReferenceFieldCreationTrait;
  use GraphEntityCreationTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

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
    'pinto',
    'graph',
  ];

  protected MediaInterface $image;
  protected Node $page;
  protected Node $article;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'graph']);
    $this->config('graph.settings')->set('default-connection', 'drupal')->save();
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container. The bundle and
    // owner features are also enabled, as the features are disabled by default. The tests list the bundle of an entity,
    // such as the content type of an article, and the owner of the entity.
    $this->enableFeatures([...Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), Bridge\Source\EventListener\BundleListener::ID, Bridge\Source\EventListener\OwnerListener::ID]);

    $this->createMediaType('image', ['id' => 'image', 'label' => 'Image']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createEntityReferenceField('node', 'article', 'field_hero', 'Hero', 'media');
    $this->createEntityReferenceField('node', 'article', 'field_related', 'Related', 'node');
    ParagraphsType::create(['id' => 'accordion', 'label' => 'Accordion'])->save();
    ParagraphsType::create(['id' => 'accordion_item', 'label' => 'Accordion item'])->save();
    $this->createParagraphsField('node', 'page', 'field_content');
    $this->createParagraphsField('paragraph', 'accordion', 'field_items');
    $this->createEntityReferenceField('paragraph', 'accordion_item', 'field_image', 'Image', 'media');

    $this->image = $this->createImage('hero.jpg');
    $item = Paragraph::create(['type' => 'accordion_item', 'field_image' => $this->image]);
    $item->save();
    $accordion = Paragraph::create(['type' => 'accordion', 'field_items' => [$item]]);
    $accordion->save();
    $this->page = Node::create(['type' => 'page', 'title' => 'About', 'field_content' => [$accordion]]);
    $this->page->save();
    $this->article = Node::create(['type' => 'article', 'title' => 'Hello', 'field_hero' => $this->image]);
    $this->article->save();
    Node::create(['type' => 'article', 'title' => 'Related', 'field_related' => $this->article])->save();

    $this->build();
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    // The graph the Graph tab reads the node map and props from.
    $this->container->set(GraphStoreInterface::class, $this->graph);
    // The graph the node of a page is read from (graph.node).
    $this->container->set(GraphNodeConverter::class, new GraphNodeConverter(fn () => $this->graph, [new EntityGraphNodeRedirect($this->container->get('router.route_provider'), $this->container->get('entity_type.manager'))], $this->container->get('request_stack'), 'drupal'));
    // The tests below cover the whole network. The Direct uses tests set the reach back.
    $this->setPreset(['uses-reach' => 'full', 'used-by-reach' => 'full', 'uses-count-reach' => 'full', 'used-by-count-reach' => 'full']);

    // The first user is uid 1, which bypasses access.
    $this->createUser();
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph']);
  }

  /**
   * @param array<mixed> $row
   *   A table row.
   * @param int $i
   *   The cell position.
   *
   * @return array<mixed>
   *   The render array of the cell.
   */
  protected function cell(array $row, int $i): array {
    $cell = $row[$i] ?? NULL;
    self::assertIsArray($cell);
    self::assertIsArray($cell['data'] ?? NULL);

    return $cell['data'];
  }

  /**
   * @phpstan-param array<mixed> $build
   */
  protected function html(array $build): string {
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

  /**
   * @return array<string, mixed>
   *   The Graph tab of an entity, as a render array.
   */
  protected function page(ContentEntityInterface $entity): array {
    return $this->container->get('class_resolver')->getInstanceFromDefinition(EntityGraphController::class)($entity, $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($entity)));
  }

  /**
   * Gets a section of the Graph tab of a content or config entity: used_by or uses.
   */
  protected function section(ContentEntityInterface|ConfigEntityInterface $entity, string $section): UiPinto\GraphTabSection {
    $node = $entity instanceof ContentEntityInterface ? Bridge\Node\DrupalEntityNode::fromEntity($entity) : Bridge\Node\DrupalConfigEntityNode::fromEntity($entity);
    $tab = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphController::class)->tab($node, $this->presetFor($node));

    return $section === 'used_by' ? $tab->usedBy : $tab->uses;
  }

  /**
   * @return list<array<mixed>>
   *   The rows of the section table: used_by or uses.
   */
  protected function table(ContentEntityInterface|ConfigEntityInterface $entity, string $section): array {
    $table = $this->section($entity, $section)->table;
    self::assertIsArray($table['#rows'] ?? NULL);
    $rows = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      $rows[] = $row;
    }

    return $rows;
  }

  /**
   * @param array<mixed> $row
   *   A table row.
   *
   * @return list<string>
   *   The links in the first cell to the graph of a node.
   */
  protected function graphLinks(array $row): array {
    self::assertIsArray($row[0] ?? NULL);
    self::assertIsArray($row[0]['data'] ?? NULL);
    \preg_match_all('/<a href="([^"]+)" class="graph-node-link"/', $this->html($row[0]['data']), $matches);

    return \array_map('rawurldecode', $matches[1]);
  }

  /**
   * @return list<list<string>>
   *   The table rows, as text.
   */
  protected function rows(ContentEntityInterface|ConfigEntityInterface $entity, string $section): array {
    $rows = [];
    foreach ($this->table($entity, $section) as $row) {
      $cells = [];
      // The path and the operations are render arrays.
      foreach (\array_slice($row, 0, 3) as $cell) {
        if (\is_array($cell)) {
          self::assertIsArray($cell['data'] ?? NULL);
          $text = \strip_tags((string) $this->container->get('renderer')->renderInIsolation($cell['data']));
        }
        else {
          $text = $cell instanceof Link ? $cell->getText() : $cell;
        }
        self::assertTrue(\is_string($text) || $text instanceof \Stringable);
        $cells[] = \trim(preg_replace('/\s+/', ' ', \html_entity_decode((string) $text)));
      }
      $rows[] = $cells;
    }

    return $rows;
  }

}
