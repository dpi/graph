<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Report\BrokenReference;
use Drupal\graph\Report\BrokenReferences;
use Drupal\graph\Report\BrokenReferencesController;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\file_put_contents;

/**
 * Tests broken references.
 *
 * A page references a deleted media item, and embeds a uuid that no media item has. The graph keeps both edges, each to
 * a node of the missing media item, and the Broken references report lists them. Without the `missing-entities`
 * feature, the graph has neither edge.
 */
#[CoversClass(Bridge\Source\EventListener\MissingEntitiesListener::class)]
#[CoversClass(Bridge\Node\MissingEntityNode::class)]
#[CoversClass(BrokenReferences::class)]
#[CoversClass(BrokenReferencesController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class MissingEntitiesTest extends KernelTestBase {

  use EntityReferenceFieldCreationTrait;
  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use UserCreationTrait;

  /**
   * A uuid that no media item has.
   */
  private const GONE = '6f0c7a52-3b1e-4d8a-9c2f-5e7d8a9b0c1d';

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
    'pinto',
    'graph',
  ];

  /**
   * The existing media item the page references and embeds.
   */
  private MediaInterface $kept;

  /**
   * The id of the deleted media item the page references.
   */
  private int $deleted;

  /**
   * The page.
   */
  private NodeInterface $page;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();
    $this->setUpCurrentUser(permissions: ['administer graph', 'access content', 'view media']);

    $this->createMediaType('image', ['id' => 'image']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createEntityReferenceField('node', 'page', 'field_media', 'Media', 'media', cardinality: -1);
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();

    $this->kept = $this->createImage('Hall');
    $deleted = $this->createImage('Poster');
    $this->deleted = (int) $deleted->id();
    $this->page = Node::create([
      'type' => 'page',
      'title' => 'Programme',
      'field_media' => [$this->kept->id(), $deleted->id()],
      'body' => [
        'value' => \sprintf('<drupal-media data-entity-type="media" data-entity-uuid="%s"></drupal-media><drupal-media data-entity-type="media" data-entity-uuid="%s"></drupal-media>', $this->kept->uuid(), self::GONE),
        'format' => 'plain_text',
      ],
    ]);
    $this->page->save();
    $deleted->delete();
  }

  /**
   * Tests that the graph keeps references to missing entities.
   *
   * The deleted media item is a separate node, without `present`. The uuid that no media item has is the node of the
   * missing entity. Each node has the edge from the page, as the page references or embeds the media item.
   */
  public function testGraph(): void {
    $this->build(['file', 'media', 'node']);

    $deleted = self::mediaNodeId($this->deleted);
    $gone = Bridge\Node\MissingEntityNode::for('media', self::GONE);
    $nodes = [];
    foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(ids: [$deleted, $gone, self::nodeId($this->kept)])) as $node => $props) {
      $nodes[$node->id()->value] = [$node::class, self::withoutOrigins($props->toArray())];
    }
    \ksort($nodes);
    self::assertSame([
      self::nodeId($this->kept)->value => [Bridge\Node\DrupalEntityNode::class, $nodes[self::nodeId($this->kept)->value][1]],
      $deleted->value => [Bridge\Node\DrupalEntityNode::class, ['type' => 'media', 'entityType' => 'media', 'entityId' => (string) $this->deleted]],
      $gone->value => [Bridge\Node\MissingEntityNode::class, ['type' => 'media', 'kind' => 'entity', 'entityType' => 'media', 'uuid' => self::GONE]],
    ], $nodes);
    self::assertTrue($nodes[self::nodeId($this->kept)->value][1]['present'] ?? NULL, 'The media item that exists is present');

    $edges = [];
    foreach ($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: self::nodeId($this->page),
    )) as $edge => $props) {
      $edges[$edge->to->id()->value] = [$props->string('relation'), $props->string('field')];
    }
    self::assertSame([Bridge\Source\Edge\Relation::REFERENCE, 'field_media'], $edges[$deleted->value] ?? NULL);
    self::assertSame([Bridge\Source\Edge\Relation::EMBED, 'body'], $edges[$gone->value] ?? NULL);
  }

  /**
   * Tests that the report lists each broken reference.
   *
   * Each row shows the type and id or uuid of the missing entity, the page, the field and the relation. The report
   * lists one entity type, or every type.
   */
  public function testReport(): void {
    $this->build(['file', 'media', 'node']);

    $references = $this->brokenReferences()->of();
    self::assertSame([
      ['media', (string) $this->deleted, FALSE, 'Programme', Bridge\Source\Edge\Relation::REFERENCE, 'field_media'],
      ['media', self::GONE, TRUE, 'Programme', Bridge\Source\Edge\Relation::EMBED, 'body'],
    ], \array_map(static fn (BrokenReference $reference): array => [$reference->entityTypeId, $reference->missing, $reference->byUuid, $reference->referrer, $reference->relation, $reference->field], $references));
    self::assertSame($this->page->toUrl()->toString(), $references[0]->referrerUrl?->toString());
    // The user cannot update the page, so the referrer has no edit form.
    self::assertNull($references[0]->referrerEdit);
    self::assertCount(2, $this->brokenReferences()->of('media'));
    self::assertSame([], $this->brokenReferences()->of('node'));

    // The page shows the intro, then the table. The page is never cached, and is for graph administrators only.
    $controller = new BrokenReferencesController($this->brokenReferences(), $this->container->get('entity_type.manager'), $this->container->get('pager.manager'));
    $page = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    self::assertStringContainsString('Media with uuid ' . self::GONE, $html);
    self::assertStringContainsString('Media ' . $this->deleted, $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);
    self::assertSame('administer graph', $this->container->get('router.route_provider')->getRouteByName('graph.broken_references')->getRequirement('_permission'));
    self::assertSame('/admin/reports/broken-references', Url::fromRoute('graph.broken_references')->toString());
  }

  /**
   * Tests that without the feature there is no broken reference.
   *
   * An edge to an entity that does not exist has no node to lead to, and is skipped.
   */
  public function testFeatureOff(): void {
    $this->disableFeatures([Bridge\Source\EventListener\MissingEntitiesListener::ID]);
    $this->build(['file', 'media', 'node']);

    self::assertSame([], $this->brokenReferences()->of());
    self::assertNull($this->graph->loadNode(Bridge\Node\MissingEntityNode::for('media', self::GONE)));
    self::assertNull($this->graph->loadNode(self::mediaNodeId($this->deleted)));
  }

  /**
   * Creates an image media item, with a file.
   */
  private function createImage(string $name): MediaInterface {
    $uri = 'public://' . \strtolower($name) . '.png';
    file_put_contents($uri, $name);
    $file = File::create(['uri' => $uri]);
    $file->save();
    $media = Media::create(['bundle' => 'image', 'name' => $name, 'field_media_image' => ['target_id' => $file->id()]]);
    $media->save();

    return $media;
  }

  /**
   * Gets the node id of a media item, whether or not the media item exists.
   */
  private static function mediaNodeId(int|string $id): Id\NodeId {
    return Id\NodeId::of(Bridge\Node\DrupalEntityNode::PREFIX . 'media:' . $id);
  }

  private function brokenReferences(): BrokenReferences {
    return new BrokenReferences($this->graph, $this->container->get(GraphEntities::class), $this->container->get('router.route_provider'));
  }

}
