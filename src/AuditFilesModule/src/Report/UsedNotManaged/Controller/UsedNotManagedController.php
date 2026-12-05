<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotManaged\Controller;

use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UsedNotManaged\Pinto as UsedNotManagedPinto;

/**
 * Builds the Dangling usage page (UsedNotManaged).
 *
 * The page lists each file id, linked to the graph page of the file, which shows the usage. Each file id also links to
 * the graph page of the usage node. When the audited graph does not have the file usage source, the page links to where
 * the source is added instead.
 *
 * @internal
 */
final class UsedNotManagedController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\UsedNotManaged\UsedNotManaged $files,
    private readonly FileUsageGraphs $graphs,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): UsedNotManagedPinto\UsedNotManagedReport {
    return new UsedNotManagedPinto\UsedNotManagedReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      graph: $this->graphs->graphUrl(),
    );
  }

  public function filtered(): Reports\UsedNotManaged\UsedNotManaged {
    return $this->files;
  }

}
