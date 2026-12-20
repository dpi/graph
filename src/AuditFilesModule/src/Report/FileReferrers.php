<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\auditfiles\FileNodes;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphPresets;

/**
 * Finds the referrers that use a file, for the reports.
 *
 * The referrers are the same as in "Used by" on the Graph tab of the file. The search goes through the carriers of the
 * Graph tab preset of the file, and stops at the Used by anchors. So a referrer is the page, not the paragraph of the
 * page. The search reads the audited graph (auditfiles.usage_resolver).
 *
 * The search follows the references of the counted revision states (AuditedRevisions::perspectives()). The search runs
 * once for each state, and a referrer that several searches find is listed once.
 *
 * @internal
 */
final readonly class FileReferrers {

  public function __construct(
    private Bridge\Usage\UsageResolver $usage,
    private GraphEntities $entities,
    private GraphPresets $presets,
    private FileNodes $files,
  ) {
  }

  /**
   * Finds the referrers of a file that the current user can view.
   *
   * @return list<Referrer>
   *   The referrers of each counted state, in the same order as on the Graph tab.
   */
  public function of(Node\NodeInterface $file): array {
    $preset = $this->presets->for($file);
    $usedBy = [];
    foreach ($this->files->revisions->perspectives() as $perspective) {
      $usages = $this->usage->withPerspective($perspective)->usedBy($file->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByReach);
      foreach ($usages as $usage) {
        $usedBy[$usage->end->node->id()->value] ??= $usage;
      }
    }
    $this->entities->preload(...\array_values($usedBy));
    $referrers = [];
    foreach ($usedBy as $usage) {
      $node = $usage->end->node;
      if ($this->entities->viewable($node)) {
        $props = $usage->end->props;
        $referrers[] = new Referrer(
          label: $this->entities->text($node, $props),
          url: $this->entities->url($node, $props),
          graph: $this->files->graph($node->id()),
        );
      }
    }

    return $referrers;
  }

}
