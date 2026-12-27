<?php

declare(strict_types=1);

namespace Drupal\graph\Sync\Event;

use Drupal\graph\Entity\Graph;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Says that a seed of a graph has ended.
 *
 * GraphSeedCommand dispatches the event once for each graph with sources, after the load of the graph. A listener
 * reads the graph only when $succeeded is TRUE. A failed seed of an emptied graph has only part of the nodes and
 * edges.
 */
final class GraphSeededEvent extends Event {

  /**
   * @param \Drupal\graph\Entity\Graph $graph
   *   The graph that was seeded.
   * @param bool $reset
   *   Whether the graph was emptied before the load.
   * @param bool $succeeded
   *   Whether every source of the graph was loaded.
   */
  public function __construct(
    public readonly Graph $graph,
    public readonly bool $reset,
    public readonly bool $succeeded,
  ) {
  }

}
