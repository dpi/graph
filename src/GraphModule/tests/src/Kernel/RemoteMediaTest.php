<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Source;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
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
 * Tests remote media, and links in text to other sites.
 *
 * Each video is one node, by canonical URL, however the URL was written. Any other page is a separate node.
 *
 * Nothing is fetched. The media type queues the thumbnails, so a new media item has the default thumbnail, and the
 * graph reads only the URL.
 */
#[CoversClass(Bridge\Source\EventListener\RemoteMediaListener::class)]
#[CoversClass(Bridge\Source\EventListener\LinkedRemoteListener::class)]
#[CoversClass(Bridge\Node\VerbatimLinkNode::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class RemoteMediaTest extends KernelTestBase {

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
    'entity_reference_revisions',
    'paragraphs',
    'graph',
  ];

  /**
   * The source field of the remote video media type.
   */
  private string $sourceField;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    $type = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    $this->sourceField = (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    // The links are read from the format output. This format changes nothing.
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
  }

  /**
   * Tests that media of the same video, with the URL written two ways, lead to one node.
   *
   * A URL of an unknown provider is a separate page node.
   */
  public function testRemoteMedia(): void {
    $short = $this->createRemoteVideo('Short link', 'https://youtu.be/dQw4w9WgXcQ?si=abc123');
    $mobile = $this->createRemoteVideo('Mobile link', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=42s');
    $player = $this->createRemoteVideo('Player', 'https://player.vimeo.com/video/76979871?badge=0');
    $other = $this->createRemoteVideo('Elsewhere', 'https://www.dailymotion.com/video/x7tgad0?playlist=x6hynp');

    $this->build(['media']);

    $remote = $this->remoteNodes();
    $web = \array_values(\array_filter(\array_keys($remote), static fn (string $id): bool => \str_starts_with($id, 'remote:web:')));
    self::assertCount(1, $web);
    self::assertSame([self::VIMEO, $web[0], self::YOUTUBE], \array_keys($remote));
    self::assertSame(
      ['normalised' => TRUE, 'provider' => 'youtube', 'resourceId' => 'dQw4w9WgXcQ', 'resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE, 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
      $remote[self::YOUTUBE],
    );
    self::assertSame('https://vimeo.com/76979871', $remote[self::VIMEO]['url']);
    self::assertSame('https://www.dailymotion.com/video/x7tgad0?playlist=x6hynp', $remote[$web[0]]['url']);

    $edges = $this->edges();
    $expected = ['default' => TRUE, 'field' => $this->sourceField, 'langcode' => '*', 'latest' => TRUE, 'references' => ['remote-media:' . $this->sourceField . ':*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::REMOTE_MEDIA];
    self::assertSame($expected, $edges[self::nodeId($short) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($mobile) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($player) . ' > ' . self::VIMEO] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($other) . ' > ' . $web[0]] ?? NULL);
  }

  /**
   * Tests that text linking to a video leads to the same node as remote media of the video.
   *
   * Text that links to a video, or embeds the video player, leads to the node of the remote media. A link to any other
   * site leads to the page node. A link to the site itself leads to no remote node.
   */
  public function testTextLinks(): void {
    $media = $this->createRemoteVideo('Watch link', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'body' => [
        'value' => '<p><a href="https://youtu.be/dQw4w9WgXcQ?si=x">Watch</a></p><iframe src="//www.youtube-nocookie.com/embed/dQw4w9WgXcQ"></iframe><p><a href="https://vimeo.com/channels/staffpicks/76979871">Also</a> <a href="https://www.Example.com/about/?utm_source=x">About</a> <a href="http://localhost/node/1">Here</a> <a href="/about">Here too</a></p>',
        'format' => 'full_html',
      ],
    ]);
    $page->save();

    $this->build(['media', 'node']);

    $about = Source\Remote\RemoteNode::of((new Source\Remote\RemoteUrls())->resource('https://www.example.com/about') ?? throw new \LogicException())->id()->value;
    self::assertEqualsCanonicalizing([self::VIMEO, self::YOUTUBE, $about], \array_keys($this->remoteNodes()), 'Not the site itself');
    self::assertSame('https://www.example.com/about', $this->remoteNodes()[$about]['url']);
    $edges = $this->edges();
    $expected = ['default' => TRUE, 'field' => 'body', 'langcode' => '*', 'latest' => TRUE, 'references' => ['link:body:*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::LINK];
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . $about] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::VIMEO] ?? NULL);
    self::assertArrayHasKey(self::nodeId($media) . ' > ' . self::YOUTUBE, $edges);
  }

  /**
   * Tests that a link as written leads to the normalised node.
   *
   * A link to another site, written differently from the canonical URL of the remote node, is also a verbatim link
   * node, which the graph can be queried for by `link`. The paragraph links to the remote node and to the verbatim
   * link, and the verbatim link links to the remote node. A link written as the canonical URL has no verbatim node.
   */
  public function testVerbatimLinks(): void {
    ParagraphsType::create(['id' => 'text', 'label' => 'Text'])->save();
    FieldStorageConfig::create(['entity_type' => 'paragraph', 'field_name' => 'field_text', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'paragraph', 'bundle' => 'text', 'field_name' => 'field_text', 'label' => 'Text'])->save();
    $paragraph = Paragraph::create([
      'type' => 'text',
      'field_text' => [
        'value' => '<a href="http://www.example.com/foo#abc">Foo</a><a href="https://example.com/bar">Bar</a>',
        'format' => 'full_html',
      ],
    ]);
    $paragraph->save();

    $this->build(['paragraph']);

    $foo = Source\Remote\RemoteNode::of((new Source\Remote\RemoteUrls())->resource('http://www.example.com/foo#abc') ?? throw new \LogicException())->id()->value;
    $written = Bridge\Node\VerbatimLinkNode::for('http://www.example.com/foo#abc')->value;
    self::assertNotSame('http://www.example.com/foo#abc', $this->remoteNodes()[$foo]['url'] ?? NULL, 'Normalised');
    self::assertTrue($this->remoteNodes()[$foo]['normalised'] ?? NULL);

    $nodes = [];
    foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(props: ['link' => 'http://www.example.com/foo#abc'])) as $node => $props) {
      $nodes[$node->id()->value] = self::withoutOrigins($props->toArray());
    }
    self::assertSame([$written => ['type' => Bridge\Node\VerbatimLinkNode::NODE_TYPE, 'kind' => Bridge\Node\EntityKind::Locator->value, 'link' => 'http://www.example.com/foo#abc', 'normalised' => FALSE]], $nodes);

    $edges = $this->edges();
    $edge = ['default' => TRUE, 'field' => 'field_text', 'langcode' => '*', 'latest' => TRUE, 'references' => ['link:field_text:*:default+latest'], 'relation' => Bridge\Source\Edge\Relation::LINK];
    self::assertSame($edge, $edges[self::nodeId($paragraph) . ' > ' . $foo] ?? NULL);
    self::assertSame($edge, $edges[self::nodeId($paragraph) . ' > ' . $written] ?? NULL);
    self::assertSame(Bridge\Source\Edge\Relation::NORMALISED, $edges[$written . ' > ' . $foo]['relation'] ?? NULL);

    // Written as the canonical URL, so there is no verbatim link node.
    $bar = Source\Remote\RemoteNode::of((new Source\Remote\RemoteUrls())->resource('https://example.com/bar') ?? throw new \LogicException())->id()->value;
    self::assertArrayHasKey(self::nodeId($paragraph) . ' > ' . $bar, $edges);
    self::assertSame([], \iterator_to_array($this->graph->nodes(new Filter\Criteria\NodeCriteria(props: ['link' => 'https://example.com/bar'])), FALSE));
  }

  /**
   * Tests that the links are the links in the format output, not the links the text was written with.
   *
   * A URL in plain text that the format turns into a link is a link. A player in an iframe that the format strips is
   * not.
   */
  public function testFormatOutput(): void {
    FilterFormat::create([
      'format' => 'restricted',
      'name' => 'Restricted',
      'filters' => [
        'filter_html' => ['status' => TRUE, 'settings' => ['allowed_html' => '<p> <a href>']],
        'filter_url' => ['status' => TRUE, 'settings' => ['filter_url_length' => 72]],
      ],
    ])->save();
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'body' => [
        'value' => '<p>Watch https://youtu.be/dQw4w9WgXcQ again.</p><iframe src="https://player.vimeo.com/video/76979871"></iframe>',
        'format' => 'restricted',
      ],
    ]);
    $page->save();

    $this->build(['node']);

    self::assertSame([self::YOUTUBE], \array_keys($this->remoteNodes()), 'Not the player the format strips');
    self::assertArrayHasKey(self::nodeId($page) . ' > ' . self::YOUTUBE, $this->edges());
  }

  /**
   * Tests that each kind of link is a separate feature.
   *
   * When a feature is turned off, the nodes the feature finds are not in the graph, and the nodes of the other feature
   * still are.
   */
  public function testFeatures(): void {
    $this->createRemoteVideo('Vimeo', 'https://vimeo.com/76979871');
    Node::create(['type' => 'page', 'title' => 'Talks', 'body' => ['value' => '<a href="https://youtu.be/dQw4w9WgXcQ">Watch</a>', 'format' => 'full_html']])->save();

    $this->disableFeatures([Bridge\Source\EventListener\RemoteMediaListener::ID]);
    $this->build(['media', 'node']);
    self::assertSame([self::YOUTUBE], \array_keys($this->remoteNodes()));

    $this->graph = $this->newGraph();
    $this->disableFeatures([Bridge\Source\EventListener\LinkedRemoteListener::ID]);
    $this->build(['media', 'node']);
    self::assertSame([self::VIMEO], \array_keys($this->remoteNodes()));
  }

  private function createRemoteVideo(string $name, string $url): MediaInterface {
    $media = Media::create(['bundle' => 'remote_video', 'name' => $name, $this->sourceField => $url]);
    $media->save();

    return $media;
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
