<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\GraphSettings;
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

/**
 * Tests what the Uses and Used by sections of a Graph tab list.
 *
 * The sections list nodes through embedded entities, as far as the reach goes, and only the nodes the user can view.
 * The tab also shows the node props, unless the settings disable the table.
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
   * The Properties table lists the node props.
   */
  public function testProperties(): void {
    $tab = $this->container->get('class_resolver')->getInstanceFromDefinition(GraphTabBuilder::class)->tab(Bridge\Node\DrupalEntityNode::fromEntity($this->article), $this->presetFor(Bridge\Node\DrupalEntityNode::fromEntity($this->article)));
    self::assertSame('Hello', $tab->props['label'] ?? NULL);
    self::assertSame('article', $tab->props['bundle'] ?? NULL);
  }

  /**
   * Tests that disabling the props removes the Properties table.
   *
   * The Graph tab shows the node props when enabled, and on a site without the setting. When disabled on the settings
   * form, the tab has no Properties table, and the sections are still there.
   */
  public function testPropertiesDisabled(): void {
    $this->config('graph.settings')->set('properties', TRUE)->save();
    $this->assertConfigSchemaByName('graph.settings');
    self::assertStringContainsString('Properties (', $this->html($this->page($this->article)));

    $this->config('graph.settings')->clear('properties')->save();
    self::assertTrue($this->container->get(GraphSettings::class)->propertiesEnabled);

    $form_state = (new FormState())->setValues(['properties' => NULL]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('properties'));
    self::assertFalse($this->container->get(GraphSettings::class)->propertiesEnabled);
    $this->assertConfigSchemaByName('graph.settings');

    $page = $this->html($this->page($this->article));
    self::assertStringNotContainsString('Properties (', $page);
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

}
