<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\graph\Traits\RemoteGraphTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the videos of the fields of the YouTube Field module.
 *
 * Each video is one node, by video id, however the URL was entered. Nothing is fetched, because the graph reads only
 * the field values.
 */
#[CoversClass(Bridge\Source\EventListener\YoutubeFieldListener::class)]
#[CoversClass(Bridge\Field\UrlField::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class YoutubeFieldTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use RemoteGraphTrait;

  private const YOUTUBE = 'remote:youtube:dQw4w9WgXcQ';

  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'filter',
    'language',
    'content_translation',
    'youtube',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'node', 'filter', 'language', 'content_translation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_videos', 'type' => 'youtube', 'cardinality' => -1])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_videos', 'label' => 'Videos'])->save();
  }

  /**
   * Tests that each video of a field leads to the node of the video.
   *
   * A page has three videos. The first item has a video id, and a URL in a form that only the YouTube Field module
   * reads. The second item has no video id, so the URL decides the node. The third item is the first video again.
   */
  public function testFieldVideos(): void {
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'field_videos' => [
        ['input' => 'https://www.youtube.com/?vi=dQw4w9WgXcQ', 'video_id' => 'dQw4w9WgXcQ'],
        ['input' => 'https://youtu.be/9bZkp7q19f0?t=42'],
        ['input' => 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'video_id' => 'dQw4w9WgXcQ'],
      ],
    ]);
    $page->save();

    $this->build(['node']);

    $remote = $this->remoteNodes();
    self::assertSame(['remote:youtube:9bZkp7q19f0', self::YOUTUBE], \array_keys($remote));
    self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $remote[self::YOUTUBE]['url']);

    $edges = $this->edges();
    $expected = ['current' => TRUE, 'field' => 'field_videos', 'langcode' => '*', 'references' => ['remote-media:field_videos:*:current'], 'relation' => Bridge\Source\Edge\Relation::REMOTE_MEDIA];
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($page) . ' > remote:youtube:9bZkp7q19f0'] ?? NULL);
  }

  /**
   * Tests that the video of each translation of a translatable field has an edge of the language.
   */
  public function testTranslations(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'page', TRUE);
    $page = Node::create(['type' => 'page', 'title' => 'Talks', 'field_videos' => [['input' => 'https://youtu.be/9bZkp7q19f0']]]);
    $page->addTranslation('fr', ['title' => 'Conférences', 'field_videos' => [['input' => 'https://youtu.be/dQw4w9WgXcQ']]]);
    $page->save();

    $this->build(['node']);

    $edges = $this->edges();
    self::assertSame('en', $edges[self::nodeId($page) . ' > remote:youtube:9bZkp7q19f0']['langcode'] ?? NULL);
    self::assertSame('fr', $edges[self::nodeId($page) . ' > ' . self::YOUTUBE]['langcode'] ?? NULL);
  }

  /**
   * Tests that the videos of the fields are a separate feature.
   */
  public function testFeature(): void {
    Node::create(['type' => 'page', 'title' => 'Talks', 'field_videos' => [['input' => 'https://youtu.be/dQw4w9WgXcQ']]])->save();

    $this->disableFeatures([Bridge\Source\EventListener\YoutubeFieldListener::ID]);
    $this->build(['node']);
    self::assertSame([], $this->remoteNodes());

    $this->graph = $this->newGraph();
    $this->enableFeatures();
    $this->build(['node']);
    self::assertSame([self::YOUTUBE], \array_keys($this->remoteNodes()));
  }

}
