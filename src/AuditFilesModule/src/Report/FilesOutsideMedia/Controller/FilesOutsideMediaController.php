<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesOutsideMedia\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FilesOutsideMedia\Pinto as FilesOutsideMediaPinto;

/**
 * Builds the Files outside media page (FilesOutsideMedia).
 *
 * The page lists each file entity that no media item is of, the `uri`, and the referrers that use the file.
 *
 * @internal
 */
final class FilesOutsideMediaController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\FilesOutsideMedia\FilesOutsideMedia $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): FilesOutsideMediaPinto\FilesOutsideMediaReport {
    return new FilesOutsideMediaPinto\FilesOutsideMediaReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
    );
  }

  public function filtered(): Reports\FilesOutsideMedia\FilesOutsideMedia {
    return $this->files;
  }

}
