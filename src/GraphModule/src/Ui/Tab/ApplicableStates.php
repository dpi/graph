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
    $undecided = static fn (Bridge\Revision\RevisionState $state): bool => $recorded->has($state) && !$states->has($state);

    $fromUsage = [];
    if ($undecided(Bridge\Revision\RevisionState::Past) && $this->usedInPast($subject, $counts)) {
      $fromUsage[] = Bridge\Revision\RevisionState::Past;
    }
    if ($undecided(Bridge\Revision\RevisionState::Latest) && self::latestDiffers($counts)) {
      $fromUsage[] = Bridge\Revision\RevisionState::Latest;
    }

    return $states->with(Bridge\Revision\RevisionStates::of(...$fromUsage));
  }

  /**
   * Checks whether the node uses something, or is used, in a past revision.
   *
   * An example is an image that an older revision of a page had.
   *
   * A search in the Past state follows only the edges that a past revision contains. So the usage is counted only when
   * the node has such an edge.
   */
  private function usedInPast(Node\NodeInterface $subject, StateCounts $counts): bool {
    return $this->hasPastEdge($subject) && !$counts->in(Bridge\Revision\RevisionState::Past)->isEmpty();
  }

  /**
   * Checks whether a past revision contains an edge from the node or to the node.
   */
  private function hasPastEdge(Node\NodeInterface $subject): bool {
    $past = Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Past)->conditions();
    $ids = [$subject->id()];
    foreach ([new Filter\Criteria\EdgeCriteria(from: $ids, conditions: $past, limit: 1), new Filter\Criteria\EdgeCriteria(to: $ids, conditions: $past, limit: 1)] as $criteria) {
      foreach ($this->graph->edges($criteria) as $edge => $edgeProps) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Checks whether the Latest counts differ from the Current counts.
   *
   * An example is a file that only a draft uses.
   */
  private static function latestDiffers(StateCounts $counts): bool {
    return !$counts->in(Bridge\Revision\RevisionState::Latest)->equals($counts->in(Bridge\Revision\RevisionState::Default));
  }

}
