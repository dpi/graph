<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the videos of the fields of the Video Embed Field module.
 *
 * Each video is one node, by canonical URL, however the URL was written. Nothing is fetched, because the graph reads
 * only the URL.
 */
#[CoversClass(Bridge\Source\EventListener\VideoEmbedFieldListener::class)]
#[CoversClass(Bridge\Field\VideoEmbedField::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class VideoEmbedFieldTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;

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
    'entity_reference_revisions',
    'paragraphs',
    'video_embed_field',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter', 'language', 'content_translation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_videos', 'type' => 'video_embed_field', 'cardinality' => -1])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_videos', 'label' => 'Videos'])->save();
  }

  /**
   * Tests that each video of a field leads to the node of the video.
   *
   * A page has two videos. The YouTube URL is a short link with a time. A remote video media item is of the same
   * YouTube video, with the URL written another way.
   */
  public function testFieldVideos(): void {
    $type = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    $sourceField = (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
    $media = Media::create(['bundle' => 'remote_video', 'name' => 'Watch link', $sourceField => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
    $media->save();
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'field_videos' => ['https://youtu.be/dQw4w9WgXcQ?t=42', 'https://vimeo.com/76979871'],
    ]);
    $page->save();

    $this->build(['media', 'node']);

    $remote = $this->remoteNodes();
    self::assertSame([self::VIMEO, self::YOUTUBE], \array_keys($remote));
    self::assertSame(
      ['normalised' => TRUE, 'provider' => 'youtube', 'resourceId' => 'dQw4w9WgXcQ', 'resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE, 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
      $remote[self::YOUTUBE],
    );
    self::assertSame('https://vimeo.com/76979871', $remote[self::VIMEO]['url']);

    $edges = $this->edges();
    $expected = ['current' => TRUE, 'field' => 'field_videos', 'langcode' => '*', 'references' => ['remote-media:field_videos:*:current'], 'relation' => Bridge\Source\Edge\Relation::REMOTE_MEDIA];
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::VIMEO] ?? NULL);
    self::assertSame(Bridge\Source\Edge\Relation::REMOTE_MEDIA, $edges[self::nodeId($media) . ' > ' . self::YOUTUBE]['relation'] ?? NULL);
  }

  /**
   * Tests that the video of a field of a paragraph leads from the paragraph to the node of the video.
   */
  public function testParagraph(): void {
    ParagraphsType::create(['id' => 'video', 'label' => 'Video'])->save();
    FieldStorageConfig::create(['entity_type' => 'paragraph', 'field_name' => 'field_video', 'type' => 'video_embed_field'])->save();
    FieldConfig::create(['entity_type' => 'paragraph', 'bundle' => 'video', 'field_name' => 'field_video', 'label' => 'Video'])->save();
    $paragraph = Paragraph::create(['type' => 'video', 'field_video' => 'https://player.vimeo.com/video/76979871']);
    $paragraph->save();

    $this->build(['paragraph']);

    self::assertSame([self::VIMEO], \array_keys($this->remoteNodes()));
    self::assertSame(
      ['current' => TRUE, 'field' => 'field_video', 'langcode' => '*', 'references' => ['remote-media:field_video:*:current'], 'relation' => Bridge\Source\Edge\Relation::REMOTE_MEDIA],
      $this->edges()[self::nodeId($paragraph) . ' > ' . self::VIMEO] ?? NULL,
    );
  }

  /**
   * Tests that the video of each translation of a translatable field has an edge of the language.
   */
  public function testTranslations(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'page', TRUE);
    $page = Node::create(['type' => 'page', 'title' => 'Talks', 'field_videos' => ['https://vimeo.com/76979871']]);
    $page->addTranslation('fr', ['title' => 'Conférences', 'field_videos' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ']]);
    $page->save();

    $this->build(['node']);

    $edges = $this->edges();
    self::assertSame('en', $edges[self::nodeId($page) . ' > ' . self::VIMEO]['langcode'] ?? NULL);
    self::assertSame('fr', $edges[self::nodeId($page) . ' > ' . self::YOUTUBE]['langcode'] ?? NULL);
  }

  /**
   * Tests that the videos of the fields are a separate feature.
   */
  public function testFeature(): void {
    Node::create(['type' => 'page', 'title' => 'Talks', 'field_videos' => ['https://vimeo.com/76979871']])->save();

    $this->disableFeatures([Bridge\Source\EventListener\VideoEmbedFieldListener::ID]);
    $this->build(['node']);
    self::assertSame([], $this->remoteNodes());

    $this->graph = $this->newGraph();
    $this->enableFeatures();
    $this->build(['node']);
    self::assertSame([self::VIMEO], \array_keys($this->remoteNodes()));
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The props of the remote nodes, keyed by id, sorted by id, as read back.
   */
  private function remoteNodes(): array {
    $nodes = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Source\Remote\RemoteNode) {
        $nodes[$node->id()->value] = self::withoutOrigins($props->toArray());
        \ksort($nodes[$node->id()->value]);
      }
    }
    \ksort($nodes);

    return $nodes;
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The edge props, keyed by "from > to".
   */
  private function edges(): array {
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      \ksort($props);
      $edges["{$from} > {$to}"] = self::withoutOrigins($props);
    }

    return $edges;
  }

}
