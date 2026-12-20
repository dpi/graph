<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Usage\UsageCounter;
use Drupal\graph\Usage\UsageCounts;

/**
 * Counts the usage of one node in each revision state, once per state.
 *
 * The Graph tab needs the counts of a state more than once. For example, the Current counts decide whether Latest
 * applies to the node, and are also the counts of the Current tab. The counts of a state are searched for on first
 * use, and kept.
 *
 * @internal
 */
final class StateCounts {

  /**
   * The counts searched for so far, by the value of the revision state.
   *
   * @var array<string, \Drupal\graph\Usage\UsageCounts>
   */
  private array $counts = [];

  private function __construct(
    private readonly UsageCounter $counter,
    private readonly Node\NodeInterface $subject,
    private readonly Preset $preset,
  ) {
  }

  /**
   * Makes the counts of a node, with the preset already chosen for the node.
   */
  public static function of(UsageCounter $counter, Node\NodeInterface $subject, Preset $preset): self {
    return new self(
      counter: $counter,
      subject: $subject,
      preset: $preset,
    );
  }

  /**
   * Counts the usage of the node in a revision state.
   */
  public function in(Bridge\Revision\RevisionState $state): UsageCounts {
    return $this->counts[$state->value] ??= $this->counter->forPreset($this->subject, $this->preset, Bridge\Revision\Perspective::of($state));
  }

}
