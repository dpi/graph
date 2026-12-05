<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ReferencedNotUsed\Controller;

use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\ReferencedNotUsed\Pinto as ReferencedNotUsedPinto;

/**
 * Builds the Untracked files page (ReferencedNotUsed).
 *
 * The page lists each file entity, the `uri`, and the referrers that use the file. When the audited graph does not have
 * the file usage source, the page links to where the source is added instead.
 *
 * @internal
 */
final class ReferencedNotUsedController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\ReferencedNotUsed\ReferencedNotUsed $files,
    private readonly FileUsageGraphs $graphs,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): ReferencedNotUsedPinto\ReferencedNotUsedReport {
    return new ReferencedNotUsedPinto\ReferencedNotUsedReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      graph: $this->graphs->graphUrl(),
    );
  }

  public function filtered(): Reports\ReferencedNotUsed\ReferencedNotUsed {
    return $this->files;
  }

}
