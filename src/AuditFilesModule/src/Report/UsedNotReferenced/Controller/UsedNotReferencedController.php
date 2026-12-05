<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotReferenced\Controller;

use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UsedNotReferenced\Pinto as UsedNotReferencedPinto;

/**
 * Builds the Stale usage page (UsedNotReferenced).
 *
 * The page lists each file entity, the `uri` and the usage. When the audited graph does not have the file usage source,
 * the page links to where the source is added instead.
 *
 * @internal
 */
final class UsedNotReferencedController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\UsedNotReferenced\UsedNotReferenced $files,
    private readonly FileUsageGraphs $graphs,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): UsedNotReferencedPinto\UsedNotReferencedReport {
    return new UsedNotReferencedPinto\UsedNotReferencedReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      graph: $this->graphs->graphUrl(),
    );
  }

  public function filtered(): Reports\UsedNotReferenced\UsedNotReferenced {
    return $this->files;
  }

}
