<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Url;
use Drupal\graph\Entity\GraphPreset;

/**
 * Stores the Graph tab settings for a graph node.
 *
 * GraphPresets::for() chooses the settings from the presets collected for the node (CollectPresetsEvent). One example
 * is a preset saved on the Presets page (GraphPreset), converted to values by PresetEntitiesListener. The defaults are
 * used when no preset is collected.
 *
 * The same settings apply to every page about a node: the Graph tab, the page of a graph node, and the map endpoint
 * (PresetConverter).
 */
final readonly class Preset {

  /**
   * @param string|null $id
   *   The id of the preset the settings come from. NULL for the defaults.
   * @param list<\Dpi\Graph\Filter\Selector> $usedByAnchors
   *   The nodes Used by lists and never looks past.
   * @param list<\Dpi\Graph\Filter\Selector> $usedByCarriers
   *   The nodes Used by passes through and shows only in paths.
   * @param list<\Dpi\Graph\Filter\Selector> $usesAnchors
   *   The nodes Uses stops at.
   * @param list<\Dpi\Graph\Filter\Selector> $usesCarriers
   *   The nodes Uses passes through and shows only in paths.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usedByReach
   *   How far Used by follows references back.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usesReach
   *   How far Uses follows references.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usedByCountReach
   *   How far the Used by count follows references back (UsageCounter).
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usesCountReach
   *   How far the Uses count follows references (UsageCounter).
   * @param \Drupal\graph\Settings\GraphTabCounts $tabCounts
   *   Which counts the label of the Graph tab on an entity shows.
   * @param \Drupal\graph\Settings\GraphTabLayout $layout
   *   The layout of the Graph tab.
   * @param \Drupal\Core\Url|null $editUrl
   *   Where the preset is edited, such as the edit form of a saved preset, as collected with the preset
   *   (CollectPresetsEvent::add()). NULL for none. The Edit preset action on the Graph tab links to the URL
   *   (PresetLocalAction). Do not change the preset itself: the same preset is shared by the pages of every node the
   *   preset is chosen for.
   */
  public function __construct(
    public ?string $id,
    public array $usedByAnchors,
    public array $usedByCarriers,
    public array $usesAnchors,
    public array $usesCarriers,
    public Bridge\Usage\Reach $usedByReach,
    public Bridge\Usage\Reach $usesReach,
    public Bridge\Usage\Reach $usedByCountReach,
    public Bridge\Usage\Reach $usesCountReach,
    public GraphTabCounts $tabCounts,
    public GraphTabLayout $layout,
    public ?Url $editUrl = NULL,
  ) {
  }

  /**
   * Checks whether the layout has the map, which the map endpoint also needs.
   */
  public function mapEnabled(): bool {
    return $this->layout->has(GraphTabBlock::Map);
  }

  /**
   * Gets the preset with a new edit URL.
   *
   * The same preset is returned when the edit URL is unchanged.
   */
  #[\NoDiscard]
  public function withEditUrl(?Url $editUrl): self {
    return $editUrl === $this->editUrl ? $this : clone($this, ['editUrl' => $editUrl]);
  }

  /**
   * Gets the settings stored in a saved preset.
   */
  public static function fromEntity(GraphPreset $preset): self {
    $reach = static fn (mixed $value): Bridge\Usage\Reach => Bridge\Usage\Reach::tryFrom(\is_string($value) ? $value : '') ?? Bridge\Usage\Reach::Direct;

    return new self(
      id: (string) $preset->id(),
      usedByAnchors: GraphSelectors::fromConfig($preset->get('used-by-anchors')),
      usedByCarriers: GraphSelectors::fromConfig($preset->get('used-by-carriers')),
      usesAnchors: GraphSelectors::fromConfig($preset->get('uses-anchors')),
      usesCarriers: GraphSelectors::fromConfig($preset->get('uses-carriers')),
      usedByReach: $reach($preset->get('used-by-reach')),
      usesReach: $reach($preset->get('uses-reach')),
      usedByCountReach: $reach($preset->get('used-by-count-reach')),
      usesCountReach: $reach($preset->get('uses-count-reach')),
      tabCounts: GraphTabCounts::tryFrom(\is_string($preset->get('tab-counts')) ? $preset->get('tab-counts') : '') ?? GraphTabCounts::None,
      layout: GraphTabLayout::fromConfig($preset->get('layout')),
    );
  }

  /**
   * Gets the settings used when no preset is chosen.
   *
   * The settings match the `default` preset the module installs:
   * - anchors: entities, URL aliases, links as written, and the front page.
   * - carriers: embedded entities (paragraphs) and the canonical URL of a page.
   * - each search and each count reaches direct uses only.
   * - the label of the Graph tab shows no counts.
   * - the default layout.
   */
  public static function defaults(): self {
    $anchors = GraphSelectors::fromConfig([
      ['type' => 'node'],
      ['type' => 'url', 'urlType' => 'alias'],
      ['type' => 'verbatim-link'],
      ['type' => 'front'],
    ]);
    $carriers = GraphSelectors::fromConfig([['kind' => 'embedded'], ['type' => 'url', 'urlType' => 'canonical']]);

    return new self(
      id: NULL,
      usedByAnchors: $anchors,
      usedByCarriers: $carriers,
      usesAnchors: $anchors,
      usesCarriers: $carriers,
      usedByReach: Bridge\Usage\Reach::Direct,
      usesReach: Bridge\Usage\Reach::Direct,
      usedByCountReach: Bridge\Usage\Reach::Direct,
      usesCountReach: Bridge\Usage\Reach::Direct,
      tabCounts: GraphTabCounts::None,
      layout: GraphTabLayout::defaults(),
    );
  }

}
