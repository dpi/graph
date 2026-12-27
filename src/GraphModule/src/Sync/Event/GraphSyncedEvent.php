<?php

declare(strict_types=1);

namespace Drupal\graph\Sync\Event;

use Dpi\Graph\Sync;
use Drupal\graph\Entity\Graph;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Says that a live graph was updated for changed entities and origins.
 *
 * EntityGraphSyncQueue dispatches the event once for each live graph, after the origins of one flush are synced. For
 * example, saving a page with two paragraphs gives one event with three plans.
 */
final class GraphSyncedEvent extends Event {

  /**
   * @param \Drupal\graph\Entity\Graph $graph
   *   The graph that was updated.
   * @param list<\Dpi\Graph\Sync\Plan> $plans
   *   The plan applied for each origin that was synced. A plan is empty when the graph already matched the origin.
   */
  public function __construct(
    public readonly Graph $graph,
    public readonly array $plans,
  ) {
  }

  /**
   * Checks whether the graph was left unchanged, because every plan was empty.
   */
  public function isEmpty(): bool {
    return \array_all($this->plans, static fn(Sync\Plan $plan): bool => $plan->isEmpty());
  }

  /**
   * Gets the nodes that the changes involve, each once.
   *
   * The nodes are the origin of each plan that changed the graph, each node that was created, updated or deleted, and
   * the two nodes of each edge that was created, updated or deleted.
   *
   * @phpstan-return list<\Dpi\Graph\Id\NodeId>
   */
  public function nodes(): array {
    $nodes = [];
    foreach ($this->plans as $plan) {
      if ($plan->isEmpty()) {
        continue;
      }
      $nodes[$plan->origin->value] = $plan->origin;
      foreach ($plan->nodes() as $change) {
        $nodes[$change->id->value] = $change->id;
      }
      foreach ($plan->edges() as $change) {
        $nodes[$change->from->value] = $change->from;
        $nodes[$change->to->value] = $change->to;
      }
    }

    return \array_values($nodes);
  }

}
