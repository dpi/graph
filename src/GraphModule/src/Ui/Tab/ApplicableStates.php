<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\graph\Settings\GraphRevisions;

/**
 * Finds the revision states that apply to a node on the Graph tab.
 *
 * A state applies because of the revisions of the node (GraphRevisions::nodeStates()), or because of the usage of the
 * node in that state. So every state can apply to a node that is not a revisionable entity.
 *
 * @internal
 */
final readonly class ApplicableStates {

  public function __construct(
    private GraphStoreInterface $graph,
  ) {
  }

  /**
   * Gets the revision states that apply to a node.
   *
   * $props are the stored props of the node, or NULL when the node is not in the graph. Only the states in $recorded
   * are checked for usage. $counts are the usage counts of the node in each state.
   */
  public function for(Node\NodeInterface $subject, ?Props\NodePropsInterface $props, Bridge\Revision\RevisionStates $recorded, StateCounts $counts): Bridge\Revision\RevisionStates {
    $states = GraphRevisions::nodeStates($props);
    // The usage decides only for a recorded state that the revisions of the node do not give.
    $fromUsage = [];
    foreach ($recorded as $state) {
      if (!$states->has($state) && $this->usedIn($subject, $state, $counts)) {
        $fromUsage[] = $state;
      }
    }

    return $states->with(Bridge\Revision\RevisionStates::of(...$fromUsage));
  }

  /**
   * Checks whether the node uses something, or is used, in a revision state.
   *
   * An example is an image that only an older revision of a page had, or a file that only a draft uses.
   *
   * A search in a state follows only the edges that a revision in the state contains. So the usage is counted only
   * when the node has such an edge.
   */
  private function usedIn(Node\NodeInterface $subject, Bridge\Revision\RevisionState $state, StateCounts $counts): bool {
    return $this->hasEdgeIn($subject, $state) && !$counts->in($state)->isEmpty();
  }

  /**
   * Checks whether a revision in a state contains an edge from the node or to the node.
   */
  private function hasEdgeIn(Node\NodeInterface $subject, Bridge\Revision\RevisionState $state): bool {
    $conditions = Bridge\Revision\Perspective::of($state)->conditions();
    $ids = [$subject->id()];
    foreach ([new Filter\Criteria\EdgeCriteria(from: $ids, conditions: $conditions, limit: 1), new Filter\Criteria\EdgeCriteria(to: $ids, conditions: $conditions, limit: 1)] as $criteria) {
      foreach ($this->graph->edges($criteria) as $edge => $edgeProps) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
