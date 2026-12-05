<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\SharedMediaFiles\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\SharedMediaFiles\Pinto as SharedMediaFilesPinto;

/**
 * Builds the Shared media files page (SharedMediaFiles).
 *
 * The page lists each file entity that two or more media items are of, the `uri`, and the media items.
 *
 * @internal
 */
final class SharedMediaFilesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\SharedMediaFiles\SharedMediaFiles $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): SharedMediaFilesPinto\SharedMediaFilesReport {
    return new SharedMediaFilesPinto\SharedMediaFilesReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
    );
  }

  public function filtered(): Reports\SharedMediaFiles\SharedMediaFiles {
    return $this->files;
  }

}
