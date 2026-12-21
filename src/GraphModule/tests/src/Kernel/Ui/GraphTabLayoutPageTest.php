<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\graph\Element\GraphLayout;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Graph tab layout of a preset, on the tab and the preset form.
 */
#[CoversClass(UiPinto\GraphTab::class)]
#[CoversClass(GraphLayout::class)]
#[CoversClass(GraphPresetForm::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabLayoutPageTest extends GraphTabTestBase {

  use SchemaCheckTestTrait;

  /**
   * The text in each block that shows the block is on the page.
   */
  private const array BLOCKS = [
    'map' => 'data-graph-map',
    'used-by' => 'Used by (',
    'uses' => 'Uses (',
    'node-properties' => 'Node properties (',
    'edge-properties-out' => 'Edge properties out (',
    'edge-properties-in' => 'Edge properties in (',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->config('graph.settings')->set('node-properties', TRUE)->set('edge-properties', TRUE)->save();
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph', GraphTabAccess::MAP_PERMISSION]);
  }

  /**
   * The `default` preset has the default layout.
   */
  public function testDefault(): void {
    self::assertSame(GraphTabLayout::defaults()->toConfig(), $this->preset()->get('layout'));
    $this->assertConfigSchemaByName('graph.preset.default');

    $html = $this->html($this->page($this->image));
    self::assertSame(['map', 'used-by', 'uses', 'node-properties', 'edge-properties-out', 'edge-properties-in'], self::order($html));
    self::assertSame(3, \substr_count($html, 'graph-tab-row--columns-1'));
    self::assertSame(1, \substr_count($html, 'graph-tab-row--columns-2'));
    // The introduction is before Used by, after the map.
    self::assertGreaterThan(\strpos($html, 'data-graph-map'), \strpos($html, 'What uses this and what it uses'));
    self::assertLessThan(\strpos($html, 'Used by ('), \strpos($html, 'What uses this and what it uses'));
  }

  /**
   * Blocks are shown in the sections and columns of the layout.
   */
  public function testColumns(): void {
    $this->setPreset(['layout' => GraphTabLayout::fromText("used-by | edge-properties-in, uses\nnode-properties, map, edge-properties-out")->toConfig()]);
    $this->assertConfigSchemaByName('graph.preset.default');

    $html = $this->html($this->page($this->image));
    self::assertSame(['used-by', 'edge-properties-in', 'uses', 'node-properties', 'map', 'edge-properties-out'], self::order($html));
    self::assertSame(1, \substr_count($html, 'graph-tab-row--columns-2'));
    self::assertSame(1, \substr_count($html, 'graph-tab-row--columns-1'));
    self::assertSame(3, \substr_count($html, 'graph-tab-row__column'));
    self::assertLessThan(\strpos($html, 'graph-tab-row--columns-2'), \strpos($html, 'What uses this and what it uses'));
  }

  /**
   * A block in no column is not shown, and the introduction is left out without Used by and Uses.
   */
  public function testUnplaced(): void {
    $this->setPreset(['layout' => GraphTabLayout::fromText('uses')->toConfig()]);
    $html = $this->html($this->page($this->image));
    self::assertSame(['uses'], self::order($html));
    self::assertStringContainsString('What uses this and what it uses', $html);

    $this->setPreset(['layout' => GraphTabLayout::fromText('map | node-properties')->toConfig()]);
    $html = $this->html($this->page($this->image));
    self::assertSame(['map', 'node-properties'], self::order($html));
    self::assertStringNotContainsString('What uses this and what it uses', $html);

    // A layout with one of the two edge blocks shows only the table of that direction.
    $this->setPreset(['layout' => GraphTabLayout::fromText('edge-properties-in')->toConfig()]);
    self::assertSame(['edge-properties-in'], self::order($this->html($this->page($this->image))));
    $this->setPreset(['layout' => GraphTabLayout::fromText('map | edge-properties-out')->toConfig()]);
    self::assertSame(['map', 'edge-properties-out'], self::order($this->html($this->page($this->image))));

    $this->setPreset(['layout' => []]);
    $this->assertConfigSchemaByName('graph.preset.default');
    self::assertSame([], self::order($this->html($this->page($this->image))));
  }

  /**
   * Placed blocks that are not shown are left out, and so are the columns and sections left empty.
   *
   * The blocks not shown are a map the user cannot view, and the Node properties and the two Edge properties tables
   * that the settings disable.
   */
  public function testHidden(): void {
    $this->config('graph.settings')->set('node-properties', FALSE)->set('edge-properties', FALSE)->save();
    $this->setUpCurrentUser([], ['access content', 'view media', 'view entity graph']);
    $this->setPreset(['layout' => GraphTabLayout::fromText("map | node-properties, edge-properties-out\nused-by | uses, edge-properties-in")->toConfig()]);
    $html = $this->html($this->page($this->image));
    self::assertSame(['used-by', 'uses'], self::order($html));
    self::assertSame(1, \substr_count($html, 'graph-tab-row '));
    self::assertSame(1, \substr_count($html, 'graph-tab-row--columns-2'));

    $this->setPreset(['layout' => GraphTabLayout::fromText("map | uses\nused-by, edge-properties-in, edge-properties-out")->toConfig()]);
    $html = $this->html($this->page($this->image));
    self::assertSame(['uses', 'used-by'], self::order($html));
    self::assertSame(2, \substr_count($html, 'graph-tab-row--columns-1'));
    self::assertStringNotContainsString('graph-tab-row--columns-2', $html);

    // The two Edge properties tables follow the edge setting only.
    $this->config('graph.settings')->set('node-properties', TRUE)->save();
    $this->setPreset(['layout' => GraphTabLayout::fromText('node-properties | edge-properties-out, edge-properties-in')->toConfig()]);
    $html = $this->html($this->page($this->image));
    self::assertSame(['node-properties'], self::order($html));
    self::assertSame(1, \substr_count($html, 'graph-tab-row--columns-1'));
    self::assertStringNotContainsString('graph-tab-row--columns-2', $html);
  }

  /**
   * The preset form saves the layout from the text of the field, and refuses text that is not a layout.
   */
  public function testForm(): void {
    $form_state = $this->submitLayout("used-by | uses\n\nmap, node-properties |\nedge-properties-out | edge-properties-in");
    self::assertSame([], $form_state->getErrors());
    self::assertSame([
      ['columns' => [['used-by'], ['uses']]],
      ['columns' => [['map', 'node-properties'], []]],
      ['columns' => [['edge-properties-out'], ['edge-properties-in']]],
    ], $this->preset()->get('layout'));
    $this->assertConfigSchemaByName('graph.preset.default');

    // The field shows the saved layout as text, with the editor's JS.
    $form = $this->container->get('form_builder')->getForm($this->presetForm());
    self::assertSame("used-by | uses\nmap, node-properties |\nedge-properties-out | edge-properties-in", $form['layout']['#value']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($form['layout']);
    self::assertStringContainsString('graph-layout', $html);
    self::assertStringContainsString('data-graph-layout-blocks="{&quot;map&quot;:&quot;Map&quot;,&quot;used-by&quot;:&quot;Used by&quot;,&quot;uses&quot;:&quot;Uses&quot;,&quot;node-properties&quot;:&quot;Node properties&quot;,&quot;edge-properties-out&quot;:&quot;Edge properties out&quot;,&quot;edge-properties-in&quot;:&quot;Edge properties in&quot;}"', $html);
    self::assertContains('graph/layout', $form['layout']['#attached']['library'] ?? []);
    // No note while the settings show the Node properties and Edge properties tables.
    self::assertStringContainsString('data-graph-layout-notes="{}"', $html);

    // A note on each table that the settings hide.
    $notes = [
      [FALSE, TRUE, '{&quot;node-properties&quot;:&quot;Off in the settings&quot;}'],
      [TRUE, FALSE, '{&quot;edge-properties-out&quot;:&quot;Off in the settings&quot;,&quot;edge-properties-in&quot;:&quot;Off in the settings&quot;}'],
      [FALSE, FALSE, '{&quot;node-properties&quot;:&quot;Off in the settings&quot;,&quot;edge-properties-out&quot;:&quot;Off in the settings&quot;,&quot;edge-properties-in&quot;:&quot;Off in the settings&quot;}'],
    ];
    foreach ($notes as [$node, $edge, $json]) {
      $this->config('graph.settings')->set('node-properties', $node)->set('edge-properties', $edge)->save();
      $form = $this->container->get('form_builder')->getForm($this->presetForm());
      $html = (string) $this->container->get('renderer')->renderInIsolation($form['layout']);
      self::assertStringContainsString('data-graph-layout-notes="' . $json . '"', $html);
    }
    $this->config('graph.settings')->set('node-properties', TRUE)->set('edge-properties', TRUE)->save();

    foreach (["map\nmap", 'map | uses | used-by', 'table'] as $text) {
      $errors = $this->submitLayout($text)->getErrors();
      self::assertArrayHasKey('layout', $errors, $text);
      self::assertStringStartsWith('The layout is not valid: ', (string) $errors['layout']);
    }
    self::assertSame("used-by | uses\nmap, node-properties |\nedge-properties-out | edge-properties-in", GraphTabLayout::fromConfig($this->preset()->get('layout'))->toText());

    // Without a layout in the values, the saved layout is kept.
    $form_state = (new FormState())->setValues(['op' => 'Save']);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertSame("used-by | uses\nmap, node-properties |\nedge-properties-out | edge-properties-in", GraphTabLayout::fromConfig($this->preset()->get('layout'))->toText());
  }

  /**
   * Submits the preset form with a layout as text, and the other values unchanged.
   */
  private function submitLayout(string $text): FormStateInterface {
    $form_state = (new FormState())->setValues(['layout' => $text, 'op' => 'Save']);
    $this->container->get('form_builder')->submitForm($this->presetForm(), $form_state);

    return $form_state;
  }

  /**
   * Gets the blocks on the page, in the order shown.
   *
   * @return list<string>
   *   The block values.
   */
  private static function order(string $html): array {
    $found = \array_filter(\array_map(static fn (string $text): int|false => \strpos($html, $text), self::BLOCKS), static fn (int|false $position): bool => $position !== FALSE);
    \asort($found);

    return \array_keys($found);
  }

}
