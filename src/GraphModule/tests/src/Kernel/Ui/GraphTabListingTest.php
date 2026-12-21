<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Props;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\Redirect\EntityGraphNodeRedirect;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\node\Entity\Node;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\file_put_contents;
use function Safe\preg_replace;

/**
 * Tests what the Uses and Used by sections of a Graph tab list.
 *
 * The sections list nodes through embedded entities, as far as the reach goes, and only the nodes the user can view.
 * The tab also shows the node props, the edges out of the node and the edges into the node, unless the settings
 * disable the tables.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(EntityGraphController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabListingTest extends GraphTabTestBase {

  use SchemaCheckTestTrait;

  /**
   * Used by lists the nodes that use the node.
   */
  public function testUsedBy(): void {
    self::assertSame([
      ['Hello', 'Article (Content)', 'Hero'],
      ['About', 'Page (Content)', 'field_content › Accordion › field_items › Accordion item › Image'],
    ], $this->rows($this->image, 'used_by'));
  }

  /**
   * The Node properties table lists the node props.
   */
  public function testNodeProperties(): void {
    $tab = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab(Bridge\Node\DrupalEntityNode::fromEntity($this->article), $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->article)));
    self::assertSame('Hello', $tab->nodeProps['label'] ?? NULL);
    self::assertSame('article', $tab->nodeProps['bundle'] ?? NULL);
  }

  /**
   * Tests that disabling the node props removes the Node properties table.
   *
   * The Graph tab shows the node props when enabled, and on a site without the setting. When disabled on the settings
   * form, the tab has no Node properties table, and the sections are still there.
   */
  public function testNodePropertiesDisabled(): void {
    $this->config('graph.settings')->set('node-properties', TRUE)->save();
    $this->assertConfigSchemaByName('graph.settings');
    self::assertStringContainsString('Node properties (', $this->html($this->page($this->article)));

    $this->config('graph.settings')->clear('node-properties')->save();
    self::assertTrue($this->container->get(GraphSettings::class)->nodePropertiesEnabled);

    $form_state = (new FormState())->setValues(['node-properties' => NULL]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('node-properties'));
    self::assertFalse($this->container->get(GraphSettings::class)->nodePropertiesEnabled);
    $this->assertConfigSchemaByName('graph.settings');

    $page = $this->html($this->page($this->article));
    self::assertStringNotContainsString('Node properties (', $page);
    self::assertStringContainsString('Uses (', $page);
    self::assertStringContainsString('Used by (', $page);
  }

  /**
   * Tests that the two Edge properties blocks list the edges out of the node and the edges into the node.
   *
   * The article references the image, and the Related article references the article. Each edge is a table of the
   * edge props, captioned with the id of the node at the other end. The blocks list the edges as stored, so an edge of
   * a future revision is listed on the tab of the current revision too.
   */
  public function testEdgeProperties(): void {
    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $article = Bridge\Node\DrupalEntityNode::fromEntity($this->article)->id();
    $url = new Bridge\Node\UrlNode('https://example.com/draft', 'https://example.com/');
    $this->graph->upsertNode($url->id(), $url->props());
    $this->graph->connect($article, $url->id(), Props\EdgeProps::of(['relation' => 'link', 'weight' => 2, 'future' => TRUE, 'label' => 'Draft link']));
    $related = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'Related']);
    $related = \reset($related);
    self::assertInstanceOf(Node::class, $related);

    $html = $this->html($this->page($this->article));
    $out = self::edgeProperties($html, 'out');
    $in = self::edgeProperties($html, 'in');
    self::assertNotNull($out);
    self::assertNotNull($in);
    foreach ([$out, $in] as $details) {
      self::assertTrue($details->hasAttribute('open'));
      foreach ($details->querySelectorAll('table') as $table) {
        self::assertSame(['Key', 'Value'], \array_map(self::text(...), \iterator_to_array($table->querySelectorAll('thead th'), FALSE)));
      }
      self::assertStringNotContainsString('Only the first', self::text($details));
    }
    // The block of the edges out of the node comes first.
    self::assertLessThan(\strpos($html, 'Edge properties in ('), \strpos($html, 'Edge properties out ('));

    $outTables = self::edgeTables($out);
    self::assertSame('Edge properties out (' . \count($outTables) . ')', self::text($out->querySelector('summary')));
    $image = self::edgeProps($outTables[(string) Bridge\Node\DrupalEntityNode::fromEntity($this->image)->id()] ?? NULL);
    self::assertSame('field_hero', $image['field'] ?? NULL);
    self::assertSame('reference', $image['relation'] ?? NULL);
    self::assertArrayNotHasKey('from', $image);
    self::assertArrayNotHasKey('to', $image);

    $inTables = self::edgeTables($in);
    $referrer = (string) Bridge\Node\DrupalEntityNode::fromEntity($related)->id();
    self::assertSame([$referrer], \array_keys($inTables));
    self::assertSame('Edge properties in (1)', self::text($in->querySelector('summary')));
    self::assertSame('field_related', self::edgeProps($inTables[$referrer] ?? NULL)['field'] ?? NULL);

    // Strings are shown as stored, other values as JSON, sorted by key.
    self::assertSame([
      'future' => 'true',
      'label' => 'Draft link',
      'relation' => 'link',
      'weight' => '2',
    ], self::edgeProps($outTables[(string) $url->id()] ?? NULL));
  }

  /**
   * Tests that an edge without props is a table with the empty text.
   */
  public function testEdgePropertiesNoProps(): void {
    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $url = new Bridge\Node\UrlNode('https://example.com/bare', 'https://example.com/');
    $this->graph->upsertNode($url->id(), $url->props());
    $this->graph->connect(Bridge\Node\DrupalEntityNode::fromEntity($this->article)->id(), $url->id(), Props\EdgeProps::of());

    $out = self::edgeProperties($this->html($this->page($this->article)), 'out');
    self::assertNotNull($out);
    $table = self::edgeTables($out)[(string) $url->id()] ?? NULL;
    self::assertNotNull($table);
    self::assertSame([], self::edgeProps($table));
    self::assertSame('The edge has no properties.', self::text($table->querySelector('tbody')));
  }

  /**
   * Tests that a layout with one of the two Edge properties blocks shows only the block of that direction.
   */
  public function testEdgePropertiesOneDirection(): void {
    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $related = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'Related']);
    $related = \reset($related);
    self::assertInstanceOf(Node::class, $related);

    $this->setPreset(['layout' => GraphTabLayout::fromText('uses | edge-properties-in')->toConfig()]);
    $html = $this->html($this->page($this->article));
    self::assertNull(self::edgeProperties($html, 'out'));
    $in = self::edgeProperties($html, 'in');
    self::assertNotNull($in);
    self::assertSame([(string) Bridge\Node\DrupalEntityNode::fromEntity($related)->id()], \array_keys(self::edgeTables($in)));

    $this->setPreset(['layout' => GraphTabLayout::fromText('edge-properties-out')->toConfig()]);
    $html = $this->html($this->page($this->article));
    self::assertNull(self::edgeProperties($html, 'in'));
    $out = self::edgeProperties($html, 'out');
    self::assertNotNull($out);
    self::assertArrayHasKey((string) Bridge\Node\DrupalEntityNode::fromEntity($this->image)->id(), self::edgeTables($out));
  }

  /**
   * Tests the texts of the two Edge properties blocks without edges.
   *
   * A URL in the graph without edges has no edges out and no edges in. A URL that is not stored is not in the graph.
   * Neither block has a table.
   */
  public function testEdgePropertiesEmpty(): void {
    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $builder = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class);
    $stored = new Bridge\Node\UrlNode('https://example.com/alone', 'https://example.com/');
    $this->graph->upsertNode($stored->id(), $stored->props());
    $missing = new Bridge\Node\UrlNode('https://example.com/gone', 'https://example.com/');

    $cases = [
      [$stored, 'out', 'The node has no edges out.'],
      [$stored, 'in', 'The node has no edges in.'],
      [$missing, 'out', 'The node is not in the graph.'],
      [$missing, 'in', 'The node is not in the graph.'],
    ];
    foreach ($cases as [$node, $direction, $empty]) {
      $details = self::edgeProperties($this->html($builder->tab($node, $this->presetFor($node))()), $direction);
      self::assertNotNull($details, $empty);
      self::assertSame('Edge properties ' . $direction . ' (0)', self::text($details->querySelector('summary')));
      self::assertNull($details->querySelector('table'));
      self::assertSame([$empty], \array_map(self::text(...), \iterator_to_array($details->querySelectorAll('p'), FALSE)));
    }
  }

  /**
   * Tests that each Edge properties block lists only the first 100 edges.
   *
   * The article has 101 links out to URLs, and one edge in from the Related article. A note after the last table of
   * the edges out of the node says that the edges are cut off.
   */
  public function testEdgePropertiesLimit(): void {
    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $article = Bridge\Node\DrupalEntityNode::fromEntity($this->article)->id();
    for ($i = 0; $i <= GraphTabBuilder::EDGE_LIMIT; $i++) {
      $url = new Bridge\Node\UrlNode('https://example.com/page-' . $i, 'https://example.com/');
      $this->graph->upsertNode($url->id(), $url->props());
      $this->graph->connect($article, $url->id(), Props\EdgeProps::of(['relation' => 'link']));
    }

    $html = $this->html($this->page($this->article));
    $out = self::edgeProperties($html, 'out');
    $in = self::edgeProperties($html, 'in');
    self::assertNotNull($out);
    self::assertNotNull($in);
    self::assertCount(100, $out->querySelectorAll('table'));
    self::assertCount(100, self::edgeTables($out));
    self::assertSame('Edge properties out (100)', self::text($out->querySelector('summary')));
    $notes = \iterator_to_array($out->querySelectorAll('p'), FALSE);
    self::assertSame(['Only the first 100 edges out of the node are listed.'], \array_map(self::text(...), $notes));
    // The note is after the last table.
    $last = \iterator_to_array($out->querySelectorAll('table'), FALSE) |> \array_last(...);
    self::assertNotNull($last);
    self::assertSame(\Dom\Node::DOCUMENT_POSITION_FOLLOWING, $last->compareDocumentPosition($notes[0]) & \Dom\Node::DOCUMENT_POSITION_FOLLOWING);
    self::assertCount(1, self::edgeTables($in));
    self::assertSame('Edge properties in (1)', self::text($in->querySelector('summary')));
    self::assertNull($in->querySelector('p'));
    self::assertStringNotContainsString('edges into the node', $html);
  }

  /**
   * Tests that disabling the edge props removes the two Edge properties tables.
   *
   * A new site has the tables disabled. The Graph tab shows the edges of the node when enabled, and on a site without
   * the setting. When disabled on the settings form, the tab has no Edge properties table, and the sections are still
   * there.
   */
  public function testEdgePropertiesDisabled(): void {
    self::assertFalse($this->config('graph.settings')->get('edge-properties'));
    self::assertFalse($this->container->get(GraphSettings::class)->edgePropertiesEnabled);
    $page = $this->html($this->page($this->article));
    self::assertStringNotContainsString('Edge properties out (', $page);
    self::assertStringNotContainsString('Edge properties in (', $page);

    $this->config('graph.settings')->set('edge-properties', TRUE)->save();
    $this->assertConfigSchemaByName('graph.settings');
    $page = $this->html($this->page($this->article));
    self::assertStringContainsString('Edge properties out (', $page);
    self::assertStringContainsString('Edge properties in (', $page);

    $this->config('graph.settings')->clear('edge-properties')->save();
    self::assertTrue($this->container->get(GraphSettings::class)->edgePropertiesEnabled);
    $page = $this->html($this->page($this->article));
    self::assertStringContainsString('Edge properties out (', $page);
    self::assertStringContainsString('Edge properties in (', $page);

    $form_state = (new FormState())->setValues(['edge-properties' => NULL]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('edge-properties'));
    self::assertFalse($this->container->get(GraphSettings::class)->edgePropertiesEnabled);
    $this->assertConfigSchemaByName('graph.settings');

    $page = $this->html($this->page($this->article));
    self::assertStringNotContainsString('Edge properties out (', $page);
    self::assertStringNotContainsString('Edge properties in (', $page);
    self::assertStringContainsString('Uses (', $page);
    self::assertStringContainsString('Used by (', $page);
  }

  /**
   * Uses lists the nodes the node contains, but not the carriers.
   */
  public function testUses(): void {
    self::assertSame([
      // The content type, which the type field references.
      ['Page', 'Content type', 'Content type'],
      ['hero.jpg', 'Image (Media)', 'field_content › Accordion › field_items › Accordion item › Image'],
      ['hero.jpg', 'File (File)', 'field_content › Accordion › field_items › Accordion item › Image › hero.jpg (Image) › Thumbnail, Image'],
    ], $this->rows($this->page, 'uses'));
    self::assertSame([], $this->rows($this->page, 'used_by'));
  }

  /**
   * Tests that a node without an entity is listed too: the file on disk of the image.
   */
  public function testUsesFileOnDisk(): void {
    file_put_contents('public://hero.jpg', 'hero');
    $this->build();

    self::assertSame(
      ['public://hero.jpg', 'public:// (File on disk)', 'field_content › Accordion › field_items › Accordion item › Image › hero.jpg (Image) › Thumbnail, Image › hero.jpg (File) › URI'],
      $this->rows($this->page, 'uses')[3] ?? NULL,
    );
    // The label links to the file.
    $row = $this->table($this->page, 'uses')[3] ?? [];
    self::assertStringContainsString('href="' . $this->container->get('file_url_generator')->generate('public://hero.jpg')->toString() . '"', $this->html($this->cell($row, 0)));
  }

  /**
   * Tests that direct uses, the default, stop one reference past the embedded entities.
   *
   * Uses goes through the paragraphs, then one reference, so the image is listed but not the file of the image.
   */
  public function testDirectUses(): void {
    $this->setPreset(['uses-reach' => 'direct']);

    self::assertSame([
      ['Page', 'Content type', 'Content type'],
      ['hero.jpg', 'Image (Media)', 'field_content › Accordion › field_items › Accordion item › Image'],
    ], $this->rows($this->page, 'uses'));
    self::assertSame([['Article', 'Content type', 'Content type'], ['hero.jpg', 'Image (Media)', 'Hero']], $this->rows($this->article, 'uses'));
    // Used by does not change.
    self::assertCount(2, $this->rows($this->image, 'used_by'));
    self::assertStringContainsString('Uses lists only what it references itself', $this->html($this->page($this->page)));
  }

  /**
   * Tests that direct users, the default, stop one reference back past the embedded entities.
   *
   * Used by goes back through the paragraphs, then one reference. So the page and the article that contain the image
   * are listed, but not the article that only references that article. Without anchors, Full reach goes on.
   */
  public function testDirectUsedBy(): void {
    $this->setPreset(['used-by-anchors' => [], 'uses-anchors' => [], 'used-by-reach' => 'direct']);

    self::assertSame([
      ['Hello', 'Article (Content)'],
      ['About', 'Page (Content)'],
    ], \array_map(static fn (array $row): array => \array_slice($row, 0, 2), $this->rows($this->image, 'used_by')));
    self::assertStringContainsString('Used by lists only what refers to it itself', $this->html($this->page($this->image)));
    // Uses does not change.
    self::assertCount(3, $this->rows($this->page, 'uses'));
  }

  /**
   * Tests that the section titles count with the preset count settings, and the rows follow the table settings.
   */
  public function testTitleCounts(): void {
    $this->setPreset(['uses-reach' => 'direct', 'uses-count-reach' => 'full']);
    self::assertCount(2, $this->rows($this->page, 'uses'));
    self::assertSame('Uses (6)', (string) $this->section($this->page, 'uses')->title);

    // The full count is the rows listed with full reach, plus the rows the user cannot view.
    $this->setPreset(['uses-reach' => 'full', 'uses-count-reach' => 'direct']);
    self::assertCount(3, $this->rows($this->page, 'uses'));
    self::assertSame(3, $this->section($this->page, 'uses')->unlisted);
    self::assertSame('Uses (4)', (string) $this->section($this->page, 'uses')->title);

    // Without anchors, Full reach goes on past the article to the article that references the article.
    $this->setPreset(['used-by-anchors' => [], 'used-by-reach' => 'direct', 'used-by-count-reach' => 'full']);
    self::assertCount(2, $this->rows($this->image, 'used_by'));
    self::assertSame('Used by (3)', (string) $this->section($this->image, 'used_by')->title);

    $this->setPreset(['used-by-reach' => 'full', 'used-by-count-reach' => 'direct']);
    self::assertCount(3, $this->rows($this->image, 'used_by'));
    self::assertSame('Used by (2)', (string) $this->section($this->image, 'used_by')->title);
  }

  /**
   * Nodes the user cannot view are counted, not listed.
   */
  public function testNoAccess(): void {
    $this->article->setUnpublished()->save();

    self::assertSame([['About', 'Page (Content)', 'field_content › Accordion › field_items › Accordion item › Image']], $this->rows($this->image, 'used_by'));
    $section = $this->section($this->image, 'used_by');
    self::assertSame(1, $section->unlisted);
    // The count in the title counts the nodes in the graph, listed or not.
    self::assertSame('Used by (2)', (string) $section->title);
    self::assertStringContainsString('One more is not listed', $this->html($section()));
  }

  /**
   * Tests that an entity deleted after the graph was built is listed as missing.
   */
  public function testMissing(): void {
    $unlisted = $this->section($this->article, 'uses')->unlisted;
    $id = $this->image->id();
    $this->image->delete();

    self::assertSame([
      ['Article', 'Content type', 'Content type'],
      [\sprintf('Media %s (missing)', $id), 'Image (Media)', 'Hero'],
      // The path goes on through the missing media, labelled by bundle.
      ['hero.jpg', 'File (File)', 'Hero › Image › Thumbnail, Image'],
    ], $this->rows($this->article, 'uses'));
    // The missing media is listed, so the unlisted count does not change.
    self::assertSame($unlisted, $this->section($this->article, 'uses')->unlisted);
  }

  /**
   * Tests that disabling the setting counts a missing entity as not listed.
   */
  public function testMissingDisabled(): void {
    $unlisted = $this->section($this->article, 'uses')->unlisted;
    $this->image->delete();

    $form_state = (new FormState())->setValues(['list-missing-entities' => NULL]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('list-missing-entities'));
    self::assertFalse($this->container->get(GraphSettings::class)->missingEntitiesListed);
    $this->assertConfigSchemaByName('graph.settings');

    self::assertSame([
      ['Article', 'Content type', 'Content type'],
      ['hero.jpg', 'File (File)', 'Hero › Image › Thumbnail, Image'],
    ], $this->rows($this->article, 'uses'));
    $section = $this->section($this->article, 'uses');
    self::assertSame($unlisted + 1, $section->unlisted);
    self::assertStringContainsString('or they no longer exist', $this->html($section()));
  }

  /**
   * Tests that a webform embedded in the text of a page is listed like an entity.
   *
   * The webform is a config entity. The webform is listed in what the page uses, by label, linked to the webform page.
   * The Graph tab of the webform lists the page.
   */
  public function testEmbeddedWebform(): void {
    $this->enableModules(['webform']);
    $this->installSchema('webform', ['webform']);
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    $contact = Webform::create(['id' => 'contact', 'title' => 'Contact']);
    $contact->save();
    $page = Node::create([
      'type' => 'page',
      'title' => 'Get in touch',
      'body' => [
        'value' => \sprintf('<drupal-entity data-embed-button="embed_webform" data-entity-type="webform" data-entity-uuid="%s" data-entity-embed-display="entity_reference:entity_reference_entity_view"></drupal-entity>', $contact->uuid()),
        'format' => 'plain_text',
      ],
    ]);
    $page->save();
    $this->build();
    // Enabling a module rebuilt the container, without the graph setUp() set on the container.
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->container->set(GraphNodeConverter::class, new GraphNodeConverter(fn () => $this->graph, [new EntityGraphNodeRedirect($this->container->get('router.route_provider'), $this->container->get('entity_type.manager'))], $this->container->get('request_stack'), 'drupal'));

    // Next to the author.
    $uses = $this->rows($page, 'uses');
    self::assertContains(['Contact', 'Webform', 'Body'], $uses);
    $row = $this->table($page, 'uses')[\array_search(['Contact', 'Webform', 'Body'], $uses, TRUE)] ?? [];
    self::assertStringContainsString('href="' . $contact->toUrl()->toString() . '"', $this->html($this->cell($row, 0)));
    self::assertSame(['/admin/graph/' . Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of('webform', 'contact'))], $this->graphLinks($row));

    self::assertSame([['Get in touch', 'Page (Content)', 'Body']], $this->rows($contact, 'used_by'));
  }

  /**
   * Gets the details element of an Edge properties table in the HTML of a Graph tab.
   *
   * $direction is `out` for the table of the edges out of the node, or `in` for the table of the edges into the node.
   */
  private static function edgeProperties(string $html, string $direction): ?\Dom\Element {
    $document = \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');
    foreach ($document->querySelectorAll('details') as $details) {
      if (\str_starts_with(self::text($details->querySelector('summary')), 'Edge properties ' . $direction . ' (')) {
        return $details;
      }
    }

    return NULL;
  }

  /**
   * Gets the tables of the edges in an Edge properties block.
   *
   * The caption of each table is the id of the node at the other end, in `<code>`.
   *
   * @return array<string, \Dom\Element>
   *   The table of each edge, keyed by the id of the node at the other end.
   */
  private static function edgeTables(\Dom\Element $details): array {
    $tables = [];
    foreach ($details->querySelectorAll('table') as $table) {
      $caption = $table->querySelector('caption');
      self::assertNotNull($caption);
      self::assertStringStartsWith('<code>', \trim($caption->innerHTML));
      $tables[self::text($caption)] = $table;
    }

    return $tables;
  }

  /**
   * Gets the edge props in the table of an edge, in the order shown.
   *
   * The key and the value of each row are each in `<code>`.
   *
   * @return array<string, string>
   *   The value text of each prop, keyed by prop key.
   */
  private static function edgeProps(?\Dom\Element $table): array {
    self::assertNotNull($table);
    $props = [];
    foreach ($table->querySelectorAll('tbody tr') as $row) {
      $cells = \iterator_to_array($row->querySelectorAll('td'), FALSE);
      // The row of the empty text has one cell.
      if (\count($cells) === 1) {
        continue;
      }
      self::assertCount(2, $cells);
      foreach ($cells as $cell) {
        self::assertStringStartsWith('<code>', \trim($cell->innerHTML));
      }
      $props[self::text($cells[0])] = self::text($cells[1]);
    }

    return $props;
  }

  /**
   * Gets the text of an element, with the white space collapsed.
   */
  private static function text(?\Dom\Node $node): string {
    return \trim(preg_replace('/\s+/', ' ', $node->textContent ?? ''));
  }

}
