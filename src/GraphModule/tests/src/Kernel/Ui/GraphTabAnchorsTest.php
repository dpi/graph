<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Drupal\Core\Form\FormState;
use Drupal\Core\Render\Element;
use Drupal\file\Entity\File;
use Drupal\graph\Controller\PropsSuggestionsController;
use Drupal\graph\Element\GraphProps;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\PropsSuggestions;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\file_put_contents;
use function Safe\json_decode;

/**
 * Tests the anchors and carriers of a Graph tab.
 *
 * The anchors and carriers decide where the search stops, what the search passes through, and what is listed. The
 * tests also cover the settings form that chooses them, and what the GraphProps field of the form suggests from the
 * same facets.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(EntityGraphController::class)]
#[CoversClass(PropsSuggestions::class)]
#[CoversClass(PropsSuggestionsController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabAnchorsTest extends GraphTabTestBase {

  /**
   * Tests that media as an anchor hides the file of the media.
   *
   * Node > media > file, with media as an anchor: the node uses the media, and the search stops there.
   */
  public function testMediaAnchor(): void {
    $this->setPreset(['uses-anchors' => [['type' => 'node'], ['type' => 'media']]]);

    self::assertSame([['Article', 'Content type', 'Content type'], ['hero.jpg', 'Image (Media)', 'Hero']], $this->rows($this->article, 'uses'));
    // Through paragraphs too.
    self::assertSame([
      ['Page', 'Content type', 'Content type'],
      ['hero.jpg', 'Image (Media)', 'field_content › Accordion › field_items › Accordion item › Image'],
    ], $this->rows($this->page, 'uses'));
    self::assertNotContains('File (File)', \array_column($this->rows($this->article, 'uses'), 1));
  }

  /**
   * Tests that each search has separate anchors.
   *
   * With media as an anchor of Uses only, Uses stops at the image, while Used by of the file goes on through the image
   * to the pages. With media as an anchor of both, Used by of the file stops at the image.
   */
  public function testSearchAnchors(): void {
    $file = File::load($this->image->get('field_media_image')->target_id);
    self::assertInstanceOf(File::class, $file);
    $this->setPreset(['uses-anchors' => [['type' => 'node'], ['type' => 'media']]]);

    self::assertNotContains('File (File)', \array_column($this->rows($this->article, 'uses'), 1));
    $firstTwo = static fn (array $rows): array => \array_map(static fn (array $row): array => \array_slice($row, 0, 2), $rows);
    self::assertSame([['Hello', 'Article (Content)'], ['About', 'Page (Content)']], $firstTwo($this->rows($file, 'used_by')));

    $this->setPreset(['used-by-anchors' => [['type' => 'node'], ['type' => 'media']]]);
    self::assertSame([['hero.jpg', 'Image (Media)']], $firstTwo($this->rows($file, 'used_by')));
  }

  /**
   * Uses stops at anchors.
   */
  public function testUsesAnchors(): void {
    $related = Node::create(['type' => 'article', 'title' => 'More', 'field_related' => $this->article]);
    $related->save();
    $this->build();

    // The content type of the article, the article the article references, but not the image of that article. Then the
    // owner of the article.
    $rows = $this->rows($related, 'uses');
    self::assertSame(['Article', 'Content type', 'Content type'], $rows[0]);
    self::assertSame(['Hello', 'Article (Content)', 'Related'], $rows[1]);
    self::assertSame(['User (User)'], \array_values(\array_unique(\array_column(\array_slice($rows, 2), 1))));
    self::assertSame(['Owner'], \array_values(\array_unique(\array_column(\array_slice($rows, 2), 2))));
  }

  /**
   * Tests that without anchors nothing stops the search.
   *
   * Used by lists every node that uses the image, apart from the carriers.
   */
  public function testNoAnchors(): void {
    $this->setPreset(['used-by-anchors' => []]);

    self::assertSame([
      ['Hello', 'Article (Content)'],
      ['Related', 'Article (Content)'],
      ['About', 'Page (Content)'],
    ], \array_map(static fn (array $row): array => \array_slice($row, 0, 2), $this->rows($this->image, 'used_by')));
  }

  /**
   * Tests that with only pages as anchors, the search passes the articles to the page.
   */
  public function testBundleAnchors(): void {
    $this->setPreset(['used-by-anchors' => [['type' => 'node', 'bundle' => 'page']]]);

    self::assertSame([['About', 'Page (Content)', 'field_content › Accordion › field_items › Accordion item › Image']], $this->rows($this->image, 'used_by'));
  }

  /**
   * The settings form saves the selectors.
   */
  public function testFormSelectors(): void {
    $key = static fn (array $props): string => GraphPresetForm::optionKey(Filter\Selector::ofProps($props));
    // A row per preset selector. The roles change, and a new selector is added with the preset.
    $this->setPreset([
      'used-by-anchors' => [['type' => 'node', 'bundle' => 'article'], ['fileSystem' => 'local-file']],
      'used-by-carriers' => [['type' => 'media']],
      'uses-anchors' => [['type' => 'paragraph']],
      'uses-carriers' => [['closed' => TRUE]],
    ]);
    $form_state = (new FormState())->setValues([
      'selectors' => [
        $key(['type' => 'node', 'bundle' => 'article']) => self::roles('used-by-anchors', 'uses-anchors'),
        $key(['fileSystem' => 'local-file']) => self::roles('uses-anchors'),
        $key(['type' => 'media']) => self::roles('used-by-carriers', 'uses-carriers'),
        $key(['type' => 'paragraph']) => self::roles('used-by-carriers', 'uses-carriers'),
        $key(['closed' => TRUE]) => self::roles('uses-carriers'),
        'new' => ['selector' => "id: '12'"] + self::roles('uses-carriers'),
      ],
      'used-by-reach' => 'full',
      'uses-reach' => 'full',
      // Save, which saves the preset.
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

    self::assertSame([], $form_state->getErrors());
    $config = $this->preset();
    self::assertSame([['type' => 'node', 'bundle' => 'article']], $config->get('used-by-anchors'));
    self::assertSame([['type' => 'media'], ['type' => 'paragraph']], $config->get('used-by-carriers'));
    self::assertSame([['type' => 'node', 'bundle' => 'article'], ['fileSystem' => 'local-file']], $config->get('uses-anchors'));
    self::assertSame([['type' => 'media'], ['type' => 'paragraph'], ['closed' => TRUE], ['id' => '12']], $config->get('uses-carriers'));
    self::assertSame('full', $config->get('used-by-reach'));
    self::assertSame('full', $config->get('uses-reach'));
    self::assertSame([['Hello', 'Article (Content)', 'Hero']], $this->rows($this->image, 'used_by'));
    // Media is now a carrier, so only the content type and the file are listed.
    self::assertSame(['Page', 'hero.jpg'], \array_column($this->rows($this->page, 'uses'), 0));

    // A fixed row per preset selector, with the roles of the selector checked. Then the row to add a selector.
    $table = $this->container->get('form_builder')->getForm($this->presetForm())['roles']['selectors'];
    $rows = [];
    foreach (Element::children($table) as $child) {
      $rows[$child] = [
        GraphProps::format($table[$child]['selector']['#default_value'] ?? []),
        \array_keys(\array_filter(\array_intersect_key($table[$child], \array_flip(['used-by-anchors', 'used-by-carriers', 'uses-anchors', 'uses-carriers'])), static fn (array $checkbox): bool => (bool) ($checkbox['#default_value'] ?? FALSE))),
      ];
    }
    self::assertSame([
      $key(['type' => 'node', 'bundle' => 'article']) => ['type: node, bundle: article', ['used-by-anchors', 'uses-anchors']],
      $key(['type' => 'media']) => ['type: media', ['used-by-carriers', 'uses-carriers']],
      $key(['type' => 'paragraph']) => ['type: paragraph', ['used-by-carriers', 'uses-carriers']],
      $key(['fileSystem' => 'local-file']) => ['fileSystem: local-file', ['uses-anchors']],
      $key(['closed' => TRUE]) => ['closed: true', ['uses-carriers']],
      $key(['id' => '12']) => ["id: '12'", ['uses-carriers']],
      'new' => ['', []],
    ], $rows);
    $article = $table[$key(['type' => 'node', 'bundle' => 'article'])];
    self::assertTrue($article['selector']['#disabled']);
    self::assertSame('remove-selector-' . $key(['type' => 'node', 'bundle' => 'article']), $article['remove']['#name']);
    // A selector of a facet is described by the facet label.
    self::assertSame('Article (Content)', $article['selector']['#description']);
    self::assertNull($table[$key(['closed' => TRUE])]['selector']['#description']);
    self::assertArrayNotHasKey('#disabled', $table['new']['selector']);
  }

  /**
   * Tests that Add and Remove change the table rows, and keep the preset as saved until Save.
   */
  public function testAddAndRemove(): void {
    $key = static fn (array $props): string => GraphPresetForm::optionKey(Filter\Selector::ofProps($props));
    $this->setPreset(['used-by-anchors' => [['type' => 'node']]]);
    $saved = $this->preset()->toArray();

    $form_state = (new FormState())->setValues([
      'selectors' => ['new' => ['selector' => 'type: media'] + self::roles('uses-anchors')],
      'add-selector' => 'Add',
    ]);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);
    self::assertSame([], $form_state->getErrors());
    $rows = $form_state->get('selector_rows');
    self::assertIsArray($rows);
    self::assertSame(['props' => ['type' => 'media'], 'roles' => ['uses-anchors']], $rows[$key(['type' => 'media'])] ?? NULL);
    self::assertArrayHasKey($key(['type' => 'node']), $rows);
    self::assertSame($saved, $this->preset()->toArray());

    // A selector that is already in the table is not added again.
    $form_state = (new FormState())->setValues([
      'selectors' => ['new' => ['selector' => 'type: node'] + self::roles('uses-anchors')],
      'add-selector' => 'Add',
    ]);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);
    self::assertArrayHasKey('selectors][new][selector', $form_state->getErrors());

    $form_state = (new FormState())->setValues(['remove-selector-' . $key(['type' => 'node']) => 'Remove']);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);
    self::assertSame([], $form_state->getErrors());
    $rows = $form_state->get('selector_rows');
    self::assertIsArray($rows);
    self::assertArrayNotHasKey($key(['type' => 'node']), $rows);
    self::assertSame($saved, $this->preset()->toArray());
  }

  /**
   * The settings form rejects invalid selectors.
   */
  public function testFormInvalidSelectors(): void {
    $key = static fn (array $props): string => GraphPresetForm::optionKey(Filter\Selector::ofProps($props));
    $this->setPreset(['used-by-anchors' => [['type' => 'node']], 'uses-carriers' => [['type' => 'media']]]);
    $submit = function (array $new): array {
      $form_state = (new FormState())->setValues([
        'selectors' => [
          // No role checked gives an error, and the selector is not removed.
          GraphPresetForm::optionKey(Filter\Selector::ofProps(['type' => 'node'])) => self::roles(),
          GraphPresetForm::optionKey(Filter\Selector::ofProps(['type' => 'media'])) => self::roles('uses-carriers'),
          'new' => $new,
        ],
        'used-by-reach' => 'full',
        'uses-reach' => 'full',
        'op' => 'Save',
      ]);
      $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

      return $form_state->getErrors();
    };

    $errors = $submit(['selector' => 'type: node, type: media'] + self::roles('used-by-anchors'));
    self::assertArrayHasKey('selectors][' . $key(['type' => 'node']), $errors);
    self::assertArrayNotHasKey('selectors][' . $key(['type' => 'media']), $errors);
    // A property in two pairs.
    self::assertArrayHasKey('selectors][new][selector', $errors);
    // A selector that is already in the table.
    self::assertArrayHasKey('selectors][new][selector', $submit(['selector' => 'type: media'] + self::roles('uses-anchors')));
    // A new selector without a role, and a role without a selector.
    self::assertArrayHasKey('selectors][new', $submit(['selector' => 'bundle: page'] + self::roles()));
    self::assertArrayHasKey('selectors][new][selector', $submit(['selector' => ''] + self::roles('uses-anchors')));
    self::assertSame([['type' => 'node']], $this->preset()->get('used-by-anchors'));
  }

  /**
   * Tests that files on disk are a facet by file system, with narrower facets by scheme.
   *
   * The files are labelled by those facets.
   */
  public function testFileFacets(): void {
    $facets = $this->container->get(GraphFacets::class);

    self::assertSame('File on disk', $facets->find(Filter\Selector::ofProps(['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM]))->last()?->label());
    self::assertSame('public:// (File on disk)', $facets->nodeLabel(Props\Props::of(['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'public'])));

    // The scheme is a separate facet, under the files, to choose a selector from.
    $schemes = \array_filter($this->container->get(PropsSuggestions::class)->suggest('public'), static fn (array $option): bool => $option['group'] === 'facets');
    self::assertContains(['fileSystem: ' . Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme: public'], \array_column($schemes, 'pairs'));
  }

  /**
   * Tests that the files of one scheme can be carriers, while the files of other schemes are listed under Uses.
   */
  public function testSchemeCarriers(): void {
    file_put_contents('public://hero.jpg', 'hero');
    $this->build();
    $this->setPreset([
      'uses-anchors' => [['type' => 'node']],
      'uses-carriers' => [['type' => 'paragraph'], ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'private']],
    ]);
    self::assertContains('public://hero.jpg', \array_column($this->rows($this->page, 'uses'), 0));

    // As a carrier, the file is only in paths.
    $this->setPreset(['uses-carriers' => [['type' => 'paragraph'], ['fileSystem' => Source\FileSystem\LocalFileNode::FILE_SYSTEM, 'scheme' => 'public']]]);
    self::assertNotContains('public://hero.jpg', \array_column($this->rows($this->page, 'uses'), 0));
  }

  /**
   * Tests that a GraphProps field suggests from the facets.
   *
   * Before a colon, the field suggests the properties starting with the text, then the facets with the text, each with
   * the facet pairs. After a colon, the field suggests the property values with the text, each as a pair, described by
   * the facets of the pair.
   */
  public function testSuggestions(): void {
    $suggestions = $this->container->get(PropsSuggestions::class);
    $groups = static fn (array $options): array => \array_values(\array_unique(\array_column($options, 'group')));

    $bun = $suggestions->suggest('Bun');
    self::assertSame(['value' => 'property-bundle', 'text' => 'bundle', 'group' => 'properties', 'property' => 'bundle'], $bun[0]);
    self::assertSame(['properties', 'facets'], $groups($bun));

    $articles = \array_values(\array_filter($suggestions->suggest('art'), static fn (array $option): bool => $option['text'] === 'Article (Content)'));
    self::assertCount(1, $articles);
    self::assertSame('facets', $articles[0]['group']);
    self::assertSame(['type: node', 'bundle: article'], $articles[0]['pairs'] ?? NULL);
    self::assertSame('type: node, bundle: article', $articles[0]['description'] ?? NULL);
    self::assertNotContains('properties', $groups($suggestions->suggest('art')));

    $values = $suggestions->suggest('bundle: ART');
    self::assertSame(['values'], $groups($values));
    self::assertContains(['value' => 'bundle: article', 'text' => 'bundle: article', 'group' => 'values', 'description' => 'Article (Content)'], $values);
    self::assertNotContains('bundle: page', \array_column($values, 'value'));
    self::assertContains('bundle: page', \array_column($suggestions->suggest('bundle:'), 'value'));
    self::assertSame([], $suggestions->suggest('nothing: x'));

    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(PropsSuggestionsController::class);
    $response = $controller->suggestions('bundle: art');
    self::assertSame(['options' => $values], json_decode((string) $response->getContent(), TRUE));
  }

  /**
   * Builds the checkboxes of a row, with the given roles checked and the other roles unchecked.
   *
   * @return array<string, int>
   *   The checkbox of each role.
   */
  private static function roles(string ...$roles): array {
    return \array_fill_keys($roles, 1) + \array_fill_keys(['used-by-anchors', 'used-by-carriers', 'uses-anchors', 'uses-carriers'], 0);
  }

}
