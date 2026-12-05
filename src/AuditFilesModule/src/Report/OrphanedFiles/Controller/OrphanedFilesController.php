<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\OrphanedFiles\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\OrphanedFiles\Pinto as OrphanedFilesPinto;
use Drupal\Core\Datetime\DateFormatterInterface;

/**
 * Builds the Orphaned files page (OrphanedFiles).
 *
 * The page lists each file, the size, and when the file was modified. A file links to the file URL when the web server
 * serves the file.
 *
 * @internal
 */
final class OrphanedFilesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\OrphanedFiles\OrphanedFiles $files,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): OrphanedFilesPinto\OrphanedFilesReport {
    return new OrphanedFilesPinto\OrphanedFilesReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      dateFormatter: $this->dateFormatter,
    );
  }

  public function filtered(): Reports\OrphanedFiles\OrphanedFiles {
    return $this->files;
  }

}
