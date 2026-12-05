<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the view and form modes and displays of an entity type are nodes.
 *
 * Each display has an edge to the bundle, to the mode, and to the definition of the formatter or widget of each field
 * the display shows.
 */
#[CoversClass(Bridge\Source\EventListener\EntityDisplayConfigListener::class)]
#[CoversClass(Bridge\Node\PluginDefinitionNode::class)]
#[CoversClass(Bridge\Node\DisplayModeNode::class)]
#[CoversClass(Bridge\Entity\DisplayModes::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityDisplayConfigTest extends KernelTestBase {

  use GraphFeaturesTrait;

  use GraphStoreTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'filter',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['field', 'system', 'node', 'filter']);
    // Run before the test builds graphs or sets services, as enabling features rebuilds the container. The bundle
    // feature is enabled too, as the bundle feature is disabled by default and a display links to the bundle.
    $this->enableFeatures([...Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), Bridge\Source\EventListener\BundleListener::ID]);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_summary', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'article', 'field_name' => 'body', 'label' => 'Body'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'article', 'field_name' => 'field_summary', 'label' => 'Summary'])->save();

    EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => 'article', 'mode' => 'default', 'status' => TRUE])
      ->setComponent('body', ['type' => 'text_default'])
      ->setComponent('field_summary', ['type' => 'text_default'])
      ->save();
    // The teaser view mode of the node module, with custom settings turned off.
    EntityViewDisplay::create(['targetEntityType' => 'node', 'bundle' => 'article', 'mode' => 'teaser', 'status' => FALSE])
      ->setComponent('body', ['type' => 'text_trimmed'])
      ->removeComponent('field_summary')
      ->save();
    EntityFormDisplay::create(['targetEntityType' => 'node', 'bundle' => 'article', 'mode' => 'default', 'status' => TRUE])
      ->setComponent('body', ['type' => 'text_textarea'])
      ->save();
  }

  /**
   * Displays lead to the bundle, the mode and the plugins.
   */
  public function testDisplays(): void {
    $this->setEnabled(TRUE);
    $this->build(['node']);

    // The edges of a display to the bundle and mode, and the edges of the two fields made here. The base fields (title,
    // uid, created, ...) have separate edges, from the default display options.
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      $relations = \explode(',', \is_string($props['relation'] ?? NULL) ? $props['relation'] : '');
      $components = \explode(',', \is_string($props['component'] ?? NULL) ? $props['component'] : '');
      if (\str_starts_with($from->value, 'drupal:config:entity_') && (\array_intersect($relations, [Bridge\Source\Edge\Relation::BUNDLE, Bridge\Source\Edge\Relation::DISPLAY_MODE]) !== [] || \array_intersect($components, ['body', 'field_summary']) !== [])) {
        $props = self::withoutOrigins($props);
        \ksort($props);
        $edges[$from->value . ' > ' . $to->value] = $props;
      }
    }
    \ksort($edges);
    // The edge of a formatter or widget names the fields that use the plugin (`component`). A display has no fields.
    $edge = static function (string $relation, ?string $component = NULL, bool $enabled = TRUE): array {
      $edge = [
        'default' => $enabled,
        'langcode' => '*',
        'latest' => $enabled,
        'references' => [$relation . '::*:' . ($enabled ? 'default+latest' : 'none')],
        'relation' => $relation,
      ];
      if ($component !== NULL) {
        $edge['component'] = $component;
      }
      \ksort($edge);
      return $edge;
    };
    $expected = [
      'drupal:config:entity_form_display:node.article.default > drupal:config:node_type:article' => $edge(Bridge\Source\Edge\Relation::BUNDLE),
      'drupal:config:entity_form_display:node.article.default > drupal:display-mode:form:node:default' => $edge(Bridge\Source\Edge\Relation::DISPLAY_MODE),
      'drupal:config:entity_form_display:node.article.default > drupal:plugin-definition:field.widget:text_textarea' => $edge(Bridge\Source\Edge\Relation::WIDGET, 'body'),
      'drupal:config:entity_view_display:node.article.default > drupal:config:node_type:article' => $edge(Bridge\Source\Edge\Relation::BUNDLE),
      'drupal:config:entity_view_display:node.article.default > drupal:display-mode:view:node:default' => $edge(Bridge\Source\Edge\Relation::DISPLAY_MODE),
      'drupal:config:entity_view_display:node.article.default > drupal:plugin-definition:field.formatter:text_default' => $edge(Bridge\Source\Edge\Relation::FORMATTER, 'body,field_summary'),
      'drupal:config:entity_view_display:node.article.teaser > drupal:display-mode:view:node:teaser' => $edge(Bridge\Source\Edge\Relation::DISPLAY_MODE, NULL, FALSE),
      'drupal:config:entity_view_display:node.article.teaser > drupal:config:node_type:article' => $edge(Bridge\Source\Edge\Relation::BUNDLE, NULL, FALSE),
      'drupal:config:entity_view_display:node.article.teaser > drupal:plugin-definition:field.formatter:text_trimmed' => $edge(Bridge\Source\Edge\Relation::FORMATTER, 'body', FALSE),
    ];
    \ksort($expected);
    self::assertSame($expected, $edges);

    // Each mode of the entity type in the Drupal registry is a node, the default mode too, whether or not a display
    // uses the mode.
    $modes = [];
    foreach ($this->graph->nodes() as $node => $nodeProps) {
      if ($node instanceof Bridge\Node\DisplayModeNode) {
        $modes[$node->id()->value] = $nodeProps['label'];
      }
    }
    \ksort($modes);
    self::assertSame([
      'drupal:display-mode:form:node:default' => 'Default',
      'drupal:display-mode:view:node:default' => 'Default',
      'drupal:display-mode:view:node:full' => 'Full content',
      'drupal:display-mode:view:node:rss' => 'RSS',
      'drupal:display-mode:view:node:teaser' => 'Teaser',
    ], $modes);
    $props = fn (string $id): array => $this->graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
      from: Id\NodeId::of($id),
      to: Id\NodeId::of($id),
      maxHops: 0,
    ))?->nodes[0]->props->toArray() ?? [];
    self::assertSame(['type' => 'display_mode', 'kind' => 'entity', 'context' => 'view', 'targetEntityType' => 'node', 'mode' => 'teaser', 'label' => 'Teaser'], self::withoutOrigins($props('drupal:display-mode:view:node:teaser')));

    // A display has no label, so the display is named by the bundle, mode and context.
    self::assertSame('Article (Content): Teaser view display', $props('drupal:config:entity_view_display:node.article.teaser')['label'] ?? NULL);
    self::assertSame('Article (Content): Default form display', $props('drupal:config:entity_form_display:node.article.default')['label'] ?? NULL);
    $display = Bridge\Node\DrupalConfigEntityNode::fromStored(Id\NodeId::of('drupal:config:entity_form_display:node.article.default'), Props\NodeProps::of());
    self::assertSame('Article (Content): Default form display', $display->label());

    $formatter = self::withoutOrigins($props('drupal:plugin-definition:field.formatter:text_default'));
    self::assertSame(['type' => 'plugin_definition', 'kind' => 'entity', 'pluginType' => 'field.formatter', 'pluginId' => 'text_default', 'provider' => 'text', 'label' => 'Default'], $formatter);
    // A plugin definition is derived from each display that uses the plugin.
    self::assertSame(['drupal:config:entity_view_display:node.article.default'], $props('drupal:plugin-definition:field.formatter:text_default')['origins'] ?? NULL);
  }

  /**
   * Tests that there is no display configuration when the feature is off, by default or on the Features page.
   */
  public function testOff(): void {
    foreach ([NULL, FALSE] as $enabled) {
      $this->setEnabled($enabled);
      $this->graph = $this->newGraph();
      $this->build(['node']);

      foreach ($this->graph->nodes() as $node => $_) {
        self::assertStringNotContainsString('entity_view', $node->id()->value);
        self::assertStringNotContainsString('entity_form', $node->id()->value);
        self::assertStringNotContainsString(Bridge\Node\PluginDefinitionNode::PREFIX, $node->id()->value);
        self::assertStringNotContainsString(Bridge\Node\DisplayModeNode::PREFIX, $node->id()->value);
      }
    }
  }

  /**
   * Enables or disables the feature, or keeps the default when NULL.
   */
  private function setEnabled(?bool $enabled): void {
    $this->setFeature(Bridge\Source\EventListener\EntityDisplayConfigListener::ID, $enabled ?? FALSE);
  }

}
