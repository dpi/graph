<?php

declare(strict_types=1);

namespace Drupal\graph\Usage;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\Preset;

/**
 * Counts the usage of a node as the node preset says.
 *
 * The count uses the preset anchors and carriers, and the preset count settings for reach. The settings of the Graph
 * tab tables are not used.
 */
final readonly class UsageCounter {

  public function __construct(
    private Bridge\Usage\UsageResolver $usage,
    private GraphPresets $presets,
  ) {
  }

  /**
   * Counts the usage of a node.
   *
   * The counts follow the edges in $perspective, such as the references of the default revisions, or every edge when
   * $perspective is NULL.
   */
  public function for(Node\NodeInterface $node, ?Bridge\Revision\Perspective $perspective = NULL): UsageCounts {
    return $this->forPreset($node, $this->presets->for($node), $perspective);
  }

  /**
   * Counts the usage of a node, with a preset already chosen for the node.
   *
   * The counts follow the edges in $perspective, such as the references of the default revisions, or every edge when
   * $perspective is NULL.
   */
  public function forPreset(Node\NodeInterface $node, Preset $preset, ?Bridge\Revision\Perspective $perspective = NULL): UsageCounts {
    return new UsageCounts(
      usedBy: $this->usedBy($node, $preset, $perspective),
      uses: $this->usage->withPerspective($perspective)->countUses($node->id(), $preset->usesAnchors, $preset->usesCarriers, reach: $preset->usesCountReach),
      usedByReach: $preset->usedByCountReach,
      usesReach: $preset->usesCountReach,
    );
  }

  /**
   * Counts what uses a node, with a preset already chosen for the node.
   *
   * The count follows the edges in $perspective, such as the references of the default revisions, or every edge when
   * $perspective is NULL.
   *
   * @phpstan-return int<0, max>
   */
  public function usedBy(Node\NodeInterface $node, Preset $preset, ?Bridge\Revision\Perspective $perspective = NULL): int {
    return $this->usage->withPerspective($perspective)->countUsedBy($node->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByCountReach);
  }

}
