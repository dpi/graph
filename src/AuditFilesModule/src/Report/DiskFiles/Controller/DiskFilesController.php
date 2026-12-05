<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles\Controller;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\DiskFiles\Pinto as DiskFilesPinto;
use Drupal\Core\Datetime\DateFormatterInterface;

/**
 * Builds the Files on disk page (DiskFiles).
 *
 * The page lists every file, or the subdirectories and files of one directory. The request query filters the files
 * (DiskFileFilter), and the props filter selects the files by props (ReportFilterForm, PropsFilter). Each file has the
 * file system, the size, when the file was modified, and whether a file entity has the file.
 *
 * The page filters change without reloading the page. A local action would keep the filter of the first page load. So
 * the Export actions are in the report (DiskFilesReport), and the filters replace the actions together with the
 * report.
 *
 * @internal
 */
final class DiskFilesController extends Reports\Controller\FileReportControllerBase {

  public const EXPORT_LOCAL_ACTION = FALSE;

  public function __construct(
    private readonly Reports\DiskFiles\DiskFiles $files,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly Reports\FileReportTable $table,
    private readonly ?Export\ReportExporter $exporter = NULL,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\DiskFiles\DiskFileFilter $filter = new Reports\DiskFiles\DiskFileFilter()): DiskFilesPinto\DiskFilesReport {
    $files = $this->files->filtered($filter);

    return new DiskFilesPinto\DiskFilesReport(
      filter: $filter,
      entries: fn(): iterable => $this->table->entries($files, $filter->propsFilter),
      directories: $files->directories(),
      dateFormatter: $this->dateFormatter,
      formats: \array_values($this->exporter?->formats() ?? []),
    );
  }

  public function filtered(Reports\DiskFiles\DiskFileFilter $filter = new Reports\DiskFiles\DiskFileFilter()): Reports\DiskFiles\DiskFiles {
    return $this->files->filtered($filter);
  }

}
