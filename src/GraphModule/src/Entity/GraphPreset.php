<?php

declare(strict_types=1);

namespace Drupal\graph\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Entity\Form\GraphPresetForm;
use Drupal\graph\Entity\ListBuilder\GraphPresetListBuilder;
use Drupal\graph\Settings\GraphTabLayout;

/**
 * Defines a preset of Graph tab settings.
 *
 * A preset stores:
 * - the anchors and carriers of each search (Used by, and Uses), each a selector of node props (GraphSelectors).
 * - how far each search and each count (UsageCounter) follows references.
 * - the layout of the Graph tab (GraphTabLayout).
 *
 * GraphPresets::for() chooses the preset for the pages of a graph node,
 * as a Preset, from the presets collected for the node (CollectPresetsEvent).
 *
 * A node is passed along with the event, and this config entity is just one of the listeners that responds.
 * By default, config is ordered by weight (lowest to highest), then the first selector that matches is chosen.
 *
 * The preset concept is useful so that different nodes (e.g entity types, bundles, etc) can have different
 * data displayed on their Usage tab.
 */
#[ConfigEntityType(
  id: 'graph_preset',
  label: new TranslatableMarkup('Graph tab preset'),
  label_collection: new TranslatableMarkup('Graph tab presets'),
  label_singular: new TranslatableMarkup('Graph tab preset'),
  label_plural: new TranslatableMarkup('Graph tab presets'),
  config_prefix: 'preset',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'weight' => 'weight',
    'status' => 'status',
  ],
  handlers: [
    'list_builder' => GraphPresetListBuilder::class,
    'form' => [
      'add' => GraphPresetForm::class,
      'edit' => GraphPresetForm::class,
      'duplicate' => GraphPresetForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'collection' => '/admin/config/graph/presets',
    'add-form' => '/admin/config/graph/presets/add',
    'edit-form' => '/admin/config/graph/presets/{graph_preset}',
    'duplicate-form' => '/admin/config/graph/presets/{graph_preset}/duplicate',
    'delete-form' => '/admin/config/graph/presets/{graph_preset}/delete',
  ],
  admin_permission: 'administer graph',
  label_count: [
    'singular' => '@count Graph tab preset',
    'plural' => '@count Graph tab presets',
  ],
  config_export: [
    'id',
    'label',
    'weight',
    'conditions',
    'used-by-anchors',
    'used-by-carriers',
    'uses-anchors',
    'uses-carriers',
    'used-by-reach',
    'uses-reach',
    'used-by-count-reach',
    'uses-count-reach',
    'tab-counts',
    'layout',
  ],
)]
final class GraphPreset extends ConfigEntityBase {

  /**
   * The machine name.
   */
  protected ?string $id = NULL;

  /**
   * Admin label.
   */
  protected ?string $label = NULL;

  /**
   * The position of the preset in the order of presets.
   */
  protected int $weight = 0;

  /**
   * The conditions a node must match for the preset to apply (PresetConditions), as a group.
   *
   * The group stores:
   * - `conjunction`: how the conditions are joined, a Conjunction value.
   * - `conditions`: each condition, a property and the value the property must have.
   * - `groups`: nested groups, not evaluated yet.
   *
   * A preset without conditions applies to every node.
   *
   * @var array{conjunction: string, conditions: list<array{property: string, value: mixed}>, groups: list<array<string, mixed>>}
   */
  protected array $conditions = ['conjunction' => 'and', 'conditions' => [], 'groups' => []];

  /**
   * Sets the defaults for the settings.
   *
   * @phpstan-param array<string, mixed> $values
   * @phpstan-param string $entity_type
   */
  public function __construct(array $values, $entity_type) {
    parent::__construct($values + [
      'used-by-anchors' => [],
      'used-by-carriers' => [],
      'uses-anchors' => [],
      'uses-carriers' => [],
      'used-by-reach' => 'direct',
      'uses-reach' => 'direct',
      'used-by-count-reach' => 'direct',
      'uses-count-reach' => 'direct',
      'tab-counts' => 'none',
      'layout' => GraphTabLayout::defaults()->toConfig(),
    ], $entity_type);
  }

  /**
   * Gets the preset weight.
   *
   * Of the presets that apply to a node, the preset with the lowest weight is used.
   */
  public function getWeight(): int {
    return $this->weight;
  }

}
