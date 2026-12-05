<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ManagedNotUsed\Controller;

use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\ManagedNotUsed\Pinto as ManagedNotUsedPinto;

/**
 * Builds the Unused files page (ManagedNotUsed).
 *
 * The page lists each file entity and the `uri`. When the audited graph does not have the file usage source, the page
 * links to where the source is added instead.
 *
 * @internal
 */
final class ManagedNotUsedController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\ManagedNotUsed\ManagedNotUsed $files,
    private readonly FileUsageGraphs $graphs,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): ManagedNotUsedPinto\ManagedNotUsedReport {
    return new ManagedNotUsedPinto\ManagedNotUsedReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      graph: $this->graphs->graphUrl(),
    );
  }

  public function filtered(): Reports\ManagedNotUsed\ManagedNotUsed {
    return $this->files;
  }

}
