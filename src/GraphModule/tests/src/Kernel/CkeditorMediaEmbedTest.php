<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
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
 * Tests the URLs that formatted text embeds with the CKEditor Media Embed module.
 *
 * Each URL is one node, by canonical URL, however the URL was written. Nothing is fetched, because the graph reads
 * only the URL of the `<oembed>` element.
 */
#[CoversClass(Bridge\Source\EventListener\CkeditorMediaEmbedListener::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class CkeditorMediaEmbedTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use RemoteGraphTrait;

  private const YOUTUBE = 'remote:youtube:dQw4w9WgXcQ';

  private const VIMEO = 'remote:vimeo:76979871';

  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'filter',
    'language',
    'content_translation',
    'ckeditor_media_embed',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    // The filter of the module is built with every format, and needs the embed provider of the module settings.
    $this->installConfig(['ckeditor_media_embed']);
    $this->installConfig(['field', 'system', 'node', 'filter', 'language', 'content_translation']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container.
    $this->enableFeatures();

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
  }

  /**
   * Tests that each media embed of a text leads to the node of the URL.
   *
   * A page embeds a YouTube video twice, with the URL written two ways, a Vimeo video, and a page of another site.
   */
  public function testEmbeds(): void {
    $page = Node::create([
      'type' => 'page',
      'title' => 'Talks',
      'body' => [
        'value' => \implode('', [
          '<p>Watch the talks.</p>',
          '<figure class="media"><oembed url="https://youtu.be/dQw4w9WgXcQ?t=42"></oembed></figure>',
          '<figure class="media"><oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed></figure>',
          '<figure class="media"><oembed url="https://vimeo.com/76979871"></oembed></figure>',
          '<figure class="media"><oembed url="https://example.org/posts/1"></oembed></figure>',
        ]),
        'format' => 'full_html',
      ],
    ]);
    $page->save();

    $this->build(['node']);

    $remote = $this->remoteNodes();
    self::assertSame([self::VIMEO, self::YOUTUBE], \array_values(\array_filter(\array_keys($remote), static fn (string $id): bool => !\str_starts_with($id, 'remote:web:'))));
    $urls = \array_column($remote, 'url');
    \sort($urls);
    self::assertSame(['https://example.org/posts/1', 'https://vimeo.com/76979871', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], $urls);

    $edges = $this->edges();
    $expected = ['current' => TRUE, 'field' => 'body', 'langcode' => '*', 'references' => ['remote-media:body:*:current'], 'relation' => Bridge\Source\Edge\Relation::REMOTE_MEDIA];
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::YOUTUBE] ?? NULL);
    self::assertSame($expected, $edges[self::nodeId($page) . ' > ' . self::VIMEO] ?? NULL);
  }

  /**
   * Tests that the media embed of each translation of a translatable field has an edge of the language.
   */
  public function testTranslations(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->container->get('content_translation.manager')->setEnabled('node', 'page', TRUE);
    $page = Node::create(['type' => 'page', 'title' => 'Talks', 'body' => ['value' => '<figure class="media"><oembed url="https://vimeo.com/76979871"></oembed></figure>', 'format' => 'full_html']]);
    $page->addTranslation('fr', ['title' => 'Conférences', 'body' => ['value' => '<figure class="media"><oembed url="https://youtu.be/dQw4w9WgXcQ?t=42"></oembed></figure>', 'format' => 'full_html']]);
    $page->save();

    $this->build(['node']);

    $edges = $this->edges();
    self::assertSame('en', $edges[self::nodeId($page) . ' > ' . self::VIMEO]['langcode'] ?? NULL);
    self::assertSame('fr', $edges[self::nodeId($page) . ' > ' . self::YOUTUBE]['langcode'] ?? NULL);
  }

  /**
   * Tests that the media embeds are a separate feature.
   */
  public function testFeature(): void {
    Node::create(['type' => 'page', 'title' => 'Talks', 'body' => ['value' => '<figure class="media"><oembed url="https://vimeo.com/76979871"></oembed></figure>', 'format' => 'full_html']])->save();

    $this->disableFeatures([Bridge\Source\EventListener\CkeditorMediaEmbedListener::ID]);
    $this->build(['node']);
    self::assertSame([], $this->remoteNodes());

    $this->graph = $this->newGraph();
    $this->enableFeatures();
    $this->build(['node']);
    self::assertSame([self::VIMEO], \array_keys($this->remoteNodes()));
  }

}
