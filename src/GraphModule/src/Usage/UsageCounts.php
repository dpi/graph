<?php

declare(strict_types=1);

namespace Drupal\graph\Usage;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * Stores how many nodes use a node, and how many nodes the node uses.
 *
 * Each count has the reach used for the count. count() returns the two counts added together.
 */
final readonly class UsageCounts implements \Countable {

  /**
   * @param int<0, max> $usedBy
   *   How many nodes use the node.
   * @param int<0, max> $uses
   *   How many nodes the node uses.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usedByReach
   *   How far the Used by count followed references back.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $usesReach
   *   How far the Uses count followed references.
   */
  public function __construct(
    public int $usedBy,
    public int $uses,
    public Bridge\Usage\Reach $usedByReach,
    public Bridge\Usage\Reach $usesReach,
  ) {
  }

  /**
   * Adds Used by and Uses together.
   *
   * @return int<0, max>
   *   The sum of both counts.
   */
  public function count(): int {
    return $this->usedBy + $this->uses;
  }

  /**
   * Checks whether both counts are zero.
   */
  public function isEmpty(): bool {
    return $this->count() === 0;
  }

  /**
   * Checks whether the Used by count and the Uses count are the same as in $other.
   */
  public function equals(self $other): bool {
    return $this->usedBy === $other->usedBy && $this->uses === $other->uses;
  }

}
