<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\GraphUpdates;

/**
 * Finds the graphs that have the file usage source.
 *
 * The file usage reports need the audited graph (AuditedGraph) to have the file usage source (FileUsageSource). The
 * file usage sync writes to every live graph that has the source, whichever graph is audited. A live graph is updated
 * as content is saved.
 *
 * @internal
 */
final readonly class FileUsageGraphs {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private AuditedGraph $audited,
  ) {
  }

  /**
   * Checks whether the audited graph has the file usage source.
   *
   * Without the source, the audited graph has no file usage.
   */
  public function audited(): bool {
    return $this->audited->hasSource(FileUsageSource::NAME);
  }

  /**
   * Checks whether a live graph has the file usage source.
   *
   * A change to file usage is synced only to a live graph.
   */
  public function anyLive(): bool {
    foreach ($this->graphs() as $graph) {
      if ($graph->updates() === GraphUpdates::Live) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Gets the URL of the page that adds the file usage source to the audited graph.
   *
   * The page is the audited graph form, or the Graphs page when there is no audited graph. Returns NULL when the
   * audited graph has the source.
   */
  public function graphUrl(): ?string {
    if ($this->audited()) {
      return NULL;
    }
    $id = $this->audited->id();

    return ($id === NULL ? Url::fromRoute('entity.graph.collection') : Url::fromRoute('entity.graph.edit_form', ['graph' => $id]))->toString();
  }

  /**
   * Loads the graphs that have the file usage source.
   *
   * @return list<\Drupal\graph\Entity\Graph>
   *   The graphs.
   */
  public function graphs(): array {
    $graphs = [];
    foreach ($this->entityTypeManager->getStorage('graph')->loadMultiple() as $graph) {
      if ($graph instanceof Graph && $graph->hasSource(FileUsageSource::NAME)) {
        $graphs[] = $graph;
      }
    }

    return $graphs;
  }

}
