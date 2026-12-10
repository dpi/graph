<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesNotOnDisk\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FilesNotOnDisk\Pinto as FilesNotOnDiskPinto;

/**
 * Builds the Files not on disk page (FilesNotOnDisk).
 *
 * The page lists each file entity whose file is not there: the id, the label and the `uri`.
 *
 * @internal
 */
final class FilesNotOnDiskController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\FilesNotOnDisk\FilesNotOnDisk $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): FilesNotOnDiskPinto\FilesNotOnDiskReport {
    return new FilesNotOnDiskPinto\FilesNotOnDiskReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
    );
  }

  public function filtered(): Reports\FilesNotOnDisk\FilesNotOnDisk {
    return $this->files;
  }

}
