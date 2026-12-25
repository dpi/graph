<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media_iframe\Plugin\media\Source\InlineFrame;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\graph\Traits\RemoteGraphTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the pages of the fields of the Iframe module.
 *
 * The page of each item is read as the uri of a link field is read. Nothing is fetched. The source field of an inline
 * frame media item (Media Inline Frame module) is such a field.
 */
#[CoversClass(Bridge\Source\EventListener\IframeFieldListener::class)]
#[CoversClass(Bridge\Field\UrlField::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class IframeFieldTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use RemoteGraphTrait;

  private const YOUTUBE = 'remote:youtube:dQw4w9WgXcQ';

  private const VIMEO = 'remote:vimeo:76979871';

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
    'language',
    'content_translation',
    'iframe',
    'media_iframe',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'language', 'content_translation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_frames', 'type' => 'iframe', 'cardinality' => -1])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_frames', 'label' => 'Frames'])->save();
  }

  /**
   * Tests that each item of a field leads to the node of the page in the iframe.
   *
   * A page has three iframes: a map on another site, the player of a YouTube video, and a path of the site.
   */
  public function testFieldFrames(): void {
    $page = Node::create([
      'type' => 'page',
      'title' => 'Venue',
      'field_frames' => [
        ['url' => 'https://maps.example.org/embed?place=12', 'title' => 'Map'],
        ['url' => 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'title' => 'Tour'],
        ['url' => 'internal:/about', 'title' => 'About'],
      ],
    ]);
    $page->save();

    $this->build(['node']);

    $remote = $this->remoteNodes();
    self::assertSame(['https://maps.example.org/embed?place=12', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], \array_column($remote, 'url'));

    $edges = $this->edges();
    self::assertSame(
      ['current' => TRUE, 'field' => 'field_frames', 'langcode' => '*', 'references' => ['link:field_frames:*:current'], 'relation' => Bridge\Source\Edge\Relation::LINK],
      $edges[self::nodeId($page) . ' > ' . \array_key_first($remote)] ?? NULL,
    );
    // The player URL is not the canonical URL of the video, so the URL as written is a node too, which leads to the
    // video.
    self::assertSame(Bridge\Source\Edge\Relation::LINK, $edges[self::nodeId($page) . ' > ' . self::YOUTUBE]['relation'] ?? NULL);
    $written = \array_keys(\array_filter($edges, static fn (array $props): bool => $props['relation'] === Bridge\Source\Edge\Relation::NORMALISED));
    self::assertCount(1, $written);
    self::assertStringEndsWith(' > ' . self::YOUTUBE, $written[0]);
    // The path of the site is a URL of the site.
    $own = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Bridge\Node\UrlNode && isset($edges[self::nodeId($page) . ' > ' . $node->id()])) {
        $own[] = $props->toArray()['url'] ?? NULL;
      }
    }
    self::assertCount(1, $own);
    self::assertIsString($own[0]);
    self::assertStringEndsWith('/about', $own[0]);
  }

  /**
   * Tests that an inline frame media item leads to the node of the page in the frame.
   *
   * The media type has the Inline frame source of the Media Inline Frame module. The source field of the media type
   * is an iframe field. A page references the media item, so the page leads to the page in the frame through the
   * media item.
   */
  public function testInlineFrameMedia(): void {
    $type = $this->createMediaType(InlineFrame::PLUGIN_ID, ['id' => 'inline_frame']);
    $sourceField = (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
    $media = Media::create(['bundle' => 'inline_frame', 'name' => 'Seating plan', $sourceField => ['url' => 'https://plans.example.org/hall/seating', 'title' => 'Seating plan']]);
    $media->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_plan', 'type' => 'entity_reference', 'settings' => ['target_type' => 'media']])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_plan', 'label' => 'Plan'])->save();
    $page = Node::create(['type' => 'page', 'title' => 'Venue', 'field_plan' => $media]);
    $page->save();

    $this->build(['media', 'node']);

    $remote = $this->remoteNodes();
    self::assertSame(['https://plans.example.org/hall/seating'], \array_column($remote, 'url'));
    $edges = $this->edges();
    self::assertSame(
      ['current' => TRUE, 'field' => $sourceField, 'langcode' => '*', 'references' => ['link:' . $sourceField . ':*:current'], 'relation' => Bridge\Source\Edge\Relation::LINK],
      $edges[self::nodeId($media) . ' > ' . \array_key_first($remote)] ?? NULL,
    );
    self::assertArrayHasKey(self::nodeId($page) . ' > ' . self::nodeId($media), $edges);
  }

  /**
   * Tests that the iframes of the fields are a separate feature.
   */
  public function testFeature(): void {
    Node::create(['type' => 'page', 'title' => 'Venue', 'field_frames' => [['url' => 'https://vimeo.com/76979871']]])->save();

    $this->disableFeatures([Bridge\Source\EventListener\IframeFieldListener::ID]);
    $this->build(['node']);
    self::assertSame([], $this->remoteNodes());

    $this->graph = $this->newGraph();
    $this->enableFeatures();
    $this->build(['node']);
    self::assertSame([self::VIMEO], \array_keys($this->remoteNodes()));
  }

}
