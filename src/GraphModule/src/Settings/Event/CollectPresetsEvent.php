<?php

declare(strict_types=1);

namespace Drupal\graph\Settings\Event;

use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\Core\Url;
use Drupal\graph\Settings\Preset;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Collects the presets that apply to a graph node.
 *
 * GraphPresets::for() dispatches the event. Each listener adds presets for the node, each with a weight and an optional
 * edit URL. The matching preset with the lowest weight is used. Of presets with equal weights, the first added is used. A
 * listener that offers a preset for some nodes only can check the node props (props()).
 *
 * PresetEntitiesListener adds the presets saved on the Presets page, each with the preset weight and edit form.
 */
final class CollectPresetsEvent extends Event {

  /**
   * The presets added, each with a weight, in the order added.
   *
   * @var list<array{preset: \Drupal\graph\Settings\Preset, weight: int}>
   */
  private array $presets = [];

  /**
   * The node props, once loaded.
   */
  private ?Props\NodePropsInterface $props = NULL;

  /**
   * @param \Dpi\Graph\Node\NodeInterface $node
   *   The node the presets are collected for.
   * @param \Closure(): ?\Dpi\Graph\Props\NodePropsInterface|null $loadProps
   *   Loads the node props, for example from the graph (GraphPresets), only when a listener asks for the props. NULL,
   *   or a closure that returns NULL for a node the graph does not have, means no props.
   */
  public function __construct(
    public readonly Node\NodeInterface $node,
    private readonly ?\Closure $loadProps = NULL,
  ) {
  }

  /**
   * Gets the node props as stored in the graph.
   *
   * The props are empty for a node the graph does not have.
   */
  public function props(): Props\NodePropsInterface {
    return $this->props ??= ($this->loadProps === NULL ? NULL : ($this->loadProps)()) ?? Props\NodeProps::of();
  }

  /**
   * Adds a preset for the node.
   *
   * The preset with the lowest $weight is used. $editUrl is where the preset is edited, as a route URL, such as the
   * preset edit form. NULL for none. The added preset gets the URL (Preset::$editUrl).
   */
  public function add(Preset $preset, int $weight = 0, ?Url $editUrl = NULL): void {
    $this->presets[] = ['preset' => $preset->withEditUrl($editUrl), 'weight' => $weight];
  }

  /**
   * @return list<\Drupal\graph\Settings\Preset>
   *   The presets sorted by weight, lowest first. Presets with equal weights stay in the order added.
   */
  public function presets(): array {
    $presets = $this->presets;
    // usort() is stable, so presets with equal weights stay in the order added.
    \usort($presets, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);

    return \array_column($presets, 'preset');
  }

  /**
   * Gets the preset with the lowest weight.
   *
   * NULL is returned when no listener added a preset.
   */
  public function first(): ?Preset {
    return \array_first($this->presets());
  }

}
