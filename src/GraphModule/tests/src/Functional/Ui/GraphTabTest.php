<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Functional\Ui;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine\SqlAdapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal\Source\EntityGraphSource;
use Dpi\Graph\Node\NodeFactoryInterface;
use Dpi\Graph\Source\GraphSourceLoader;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphPresetTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\json_decode;

/**
 * Tests the Graph tab as served to a browser.
 *
 * The tests cover the Graph tab of an article, with the settings changed between requests, and the Graph tabs of a
 * remote video and the media item of the video.
 *
 * The kernel tests (GraphTab*Test, RemoteMediaTest) cover what a tab lists. These tests check the pages a user gets.
 * The site graph is a separate SQLite file ($settings['graph']) in the site directory of the test, so the graph is
 * deleted with that directory. The graph of the drupal:// connection, in the namespace of the table prefix of the test,
 * would be left in the database the tests run on, as Drupal drops only the prefixed tables.
 */
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabTest extends BrowserTestBase {

  use EntityReferenceFieldCreationTrait;
  use GraphPresetTrait;
  use MediaTypeCreationTrait;

  private const USES = '//details[summary[contains(., "Uses")]]//table';

  private const USED_BY = '//details[summary[contains(., "Used by")]]//table';

  protected static $modules = ['node', 'media', 'file', 'image', 'field', 'block', 'graph'];

  protected $defaultTheme = 'stark';

  protected function prepareSettings(): void {
    parent::prepareSettings();
    $this->writeSettings([
      'settings' => [
        'graph' => (object) [
          'value' => ['connections' => ['test' => 'sqlite:///' . $this->graphFile()], 'default' => 'test'],
          'required' => TRUE,
        ],
      ],
    ]);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalLogin($this->drupalCreateUser(['access content', 'view media', 'view entity graph']));
  }

  /**
   * Tests that Uses follows the reach and the anchors.
   *
   * An article uses an image media item that contains a file. Uses lists the media, and lists the file only with Full
   * reach and while media is not an anchor.
   */
  public function testUsesReachAnchors(): void {
    $this->createMediaType('image', ['id' => 'image', 'label' => 'Image']);
    $this->createEntityReferenceField('node', 'article', 'field_hero', 'Hero', 'media');
    $file = File::create(['uri' => 'public://hero-file.jpg', 'filename' => 'hero-file.jpg']);
    $file->setPermanent();
    $file->save();
    $media = Media::create(['bundle' => 'image', 'name' => 'Hero image', 'field_media_image' => ['target_id' => $file->id(), 'alt' => 'Hero']]);
    $media->save();
    $article = Node::create(['type' => 'article', 'title' => 'Hello', 'field_hero' => $media]);
    $article->save();
    $this->buildGraph(['file', 'media', 'node']);
    $tab = 'node/' . $article->id() . '/graph';

    // Direct uses, the default, stops one reference past the article: the media, not the file of the media. The site
    // graph has the features enabled by default, so no bundle: neither the content type nor the media type.
    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Uses (1)');
    $this->assertSession()->elementTextContains('xpath', self::USES, 'Hero image');
    $this->assertSession()->pageTextNotContains('hero-file.jpg');

    // Full reach goes through the media to the file.
    $this->setPreset(['uses-reach' => 'full', 'uses-count-reach' => 'full']);
    $this->drupalGet($tab);
    $this->assertSession()->pageTextContains('Uses (2)');
    $this->assertSession()->elementTextContains('xpath', self::USES, 'Hero image');
    $this->assertSession()->elementTextContains('xpath', self::USES, 'hero-file.jpg');

    // With media as an anchor, the search stops at the media again, with Full reach or not.
    $this->setPreset(['used-by-anchors' => [['type' => 'node'], ['type' => 'media']], 'uses-anchors' => [['type' => 'node'], ['type' => 'media']]]);
    $this->drupalGet($tab);
    $this->assertSession()->pageTextContains('Uses (1)');
    $this->assertSession()->elementTextContains('xpath', self::USES, 'Image (Media)');
    $this->assertSession()->pageTextNotContains('hero-file.jpg');

    // The tab label has no counts until the preset asks for counts, on the tabs of the real page.
    $this->drupalPlaceBlock('local_tasks_block');
    $tabLabel = static fn (string $label): string => "//a[normalize-space(text())='{$label}']";
    $this->setPreset(['tab-counts' => 'none']);
    $this->drupalGet($tab);
    $this->assertSession()->elementExists('xpath', $tabLabel('Graph'));
    // As badges, which the module enables when installed: the number in the badge, not in brackets, with the styles.
    $this->setPreset(['tab-counts' => 'uses', 'uses-count-reach' => 'direct']);
    $this->drupalGet($tab);
    $this->assertSession()->elementExists('xpath', "//a[contains(., 'Graph')]/span[@class='graph-tab-count-badges']/span[@class='graph-tab-count-badge' and contains(., '1')]");
    $this->assertSession()->elementNotExists('xpath', $tabLabel('Graph (1)'));
    $this->assertSession()->responseContains('css/graph-tab-count-badges.css');

    // In brackets, when the module settings disable badges, on the tab and on the entity page.
    $this->config('graph.settings')->set('tab-count-badges', FALSE)->save();
    $this->drupalGet($tab);
    $this->assertSession()->elementExists('xpath', $tabLabel('Graph (1)'));
    $this->drupalGet('node/' . $article->id());
    $this->assertSession()->elementExists('xpath', $tabLabel('Graph (1)'));
  }

  /**
   * Tests that a remote video and the media item of the video list each other.
   *
   * An article uses a remote video media item of a YouTube video, written as a short link. The media item uses the
   * video, by canonical URL and linked to the URL. The page of the video lists the media item.
   *
   * The media type queues the thumbnails, so nothing is fetched.
   */
  public function testRemoteVideo(): void {
    $video = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
    $type = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'label' => 'Remote video', 'queue_thumbnail_downloads' => TRUE]);
    $field = (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
    $this->createEntityReferenceField('node', 'article', 'field_video', 'Video', 'media');
    $media = Media::create(['bundle' => 'remote_video', 'name' => 'Keynote recording', $field => 'https://youtu.be/dQw4w9WgXcQ?si=abc']);
    $media->save();
    Node::create(['type' => 'article', 'title' => 'Keynote', 'field_video' => $media])->save();
    $this->buildGraph(['media', 'node']);
    $this->setPreset(['used-by-anchors' => [['type' => 'node'], ['type' => 'media'], ['resourceType' => 'remote']], 'uses-anchors' => [['type' => 'node'], ['type' => 'media'], ['resourceType' => 'remote']]]);

    $this->drupalGet(Url::fromRoute('entity.media.graph', ['media' => $media->id()]));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('xpath', self::USES . '//a[@href="' . $video . '"][normalize-space()="' . $video . '"]');

    $this->drupalGet('admin/graph/remote:youtube:dQw4w9WgXcQ');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextContains('xpath', self::USED_BY, 'Keynote recording');
  }

  /**
   * Tests that the map is served only to users who can view the map.
   *
   * The same applies to the map endpoint, which returns the neighborhood of the article as JSON. Neither is served
   * while the map is off.
   */
  public function testMapAccess(): void {
    $article = Node::create(['type' => 'article', 'title' => 'Hello']);
    $article->save();
    $this->buildGraph(['node']);
    $id = 'drupal:entity:node:' . $article->id();
    $tab = 'node/' . $article->id() . '/graph';
    $endpoint = Url::fromRoute('graph.neighborhood', ['id' => $id]);

    // Without the permission to view the graph of an entity, there is no tab.
    $this->drupalLogin($this->drupalCreateUser(['access content', 'view graph map']));
    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet($endpoint);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content', 'view entity graph']));
    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '[data-graph-map]');
    $this->drupalGet($endpoint);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content', 'view entity graph', 'view graph map']));
    $this->drupalGet($tab);
    $this->assertSession()->elementExists('css', '[data-graph-map][data-subject="' . $id . '"]');
    $this->assertSession()->elementExists('css', '[data-graph-map-fullscreen]');
    $json = $this->drupalGet($endpoint, ['query' => ['hops' => 1]]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseHeaderContains('Content-Type', 'application/json');
    $data = json_decode($json, TRUE);
    self::assertIsArray($data);
    self::assertIsArray($data['nodes'] ?? NULL);
    self::assertIsArray($data['nodes'][0] ?? NULL);
    self::assertSame($id, $data['nodes'][0]['id'] ?? NULL);
    // How long the search took, on the test connection.
    self::assertIsNumeric($data['took'] ?? NULL);
    self::assertSame('test', $data['connection'] ?? NULL);

    $this->setPreset(['layout' => [['columns' => [['used-by'], ['uses']]]]]);
    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '[data-graph-map]');
    $this->drupalGet($endpoint);
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Tests that the Edit preset action links to the preset edit form and back.
   *
   * Edit preset is a local action of the Graph tab. The action links to the edit form of the page preset, for users who
   * can edit the preset. Saving the preset returns to the tab. The defaults, with no preset saved, have no edit link.
   */
  public function testEditPreset(): void {
    $this->drupalPlaceBlock('local_actions_block');
    $article = Node::create(['type' => 'article', 'title' => 'Hello']);
    $article->save();
    $this->buildGraph(['node']);
    $tab = Url::fromRoute('entity.node.graph', ['node' => $article->id()]);
    $destination = $tab->toString();

    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkNotExists('Edit preset');

    $this->drupalLogin($this->drupalCreateUser(['access content', 'view entity graph', 'administer graph']));
    $this->drupalGet($tab);
    $this->assertSession()->linkByHrefExists(Url::fromRoute('entity.graph_preset.edit_form', ['graph_preset' => 'default'], ['query' => ['destination' => $destination]])->toString());
    $this->clickLink('Edit preset');
    $this->assertSession()->addressEquals(Url::fromRoute('entity.graph_preset.edit_form', ['graph_preset' => 'default']));
    $this->submitForm(['uses-reach' => 'full'], 'Save');
    $this->assertSession()->addressEquals($tab);
    self::assertSame('full', $this->preset()->get('uses-reach'));

    $this->preset()->delete();
    $this->drupalGet($tab);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkNotExists('Edit preset');
  }

  /**
   * Builds the site graph from the entities the test has created.
   *
   * @param list<string> $entityTypeIds
   *   The entity types to load.
   */
  private function buildGraph(array $entityTypeIds): void {
    // With the features the site graph enables (graph_install()). The container from before the graph was added has
    // no features.
    $this->rebuildContainer();
    $adapter = new SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->graphFile()]));
    $adapter->setNodeFactory(\Drupal::service(NodeFactoryInterface::class));
    $graph = new AdapterGraphStore($adapter);
    $graph->ensureSchema();
    GraphSourceLoader::load(\Drupal::service(EntityGraphSource::class)->withEntityTypes($entityTypeIds), $graph);
  }

  /**
   * Gets the site graph of the test: a SQLite file in the site directory.
   */
  private function graphFile(): string {
    return DRUPAL_ROOT . '/' . $this->siteDirectory . '/graph.sqlite';
  }

}
