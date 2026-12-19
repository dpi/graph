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
   */
  public function for(Node\NodeInterface $node): UsageCounts {
    return $this->forPreset($node, $this->presets->for($node));
  }

  /**
   * Counts the usage of a node, with a preset already chosen for the node.
   */
  public function forPreset(Node\NodeInterface $node, Preset $preset): UsageCounts {
    return new UsageCounts(
      usedBy: $this->usedBy($node, $preset),
      uses: $this->usage->countUses($node->id(), $preset->usesAnchors, $preset->usesCarriers, reach: $preset->usesCountReach),
      usedByReach: $preset->usedByCountReach,
      usesReach: $preset->usesCountReach,
    );
  }

  /**
   * Counts what uses a node, with a preset already chosen for the node.
   *
   * @phpstan-return int<0, max>
   */
  public function usedBy(Node\NodeInterface $node, Preset $preset): int {
    return $this->usage->countUsedBy($node->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByCountReach);
  }

}
