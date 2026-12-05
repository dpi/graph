<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingFiles\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MissingFiles\Pinto as MissingFilesPinto;

/**
 * Builds the Broken file links page (MissingFiles).
 *
 * The page lists each file, and the referrers that use the file.
 *
 * @internal
 */
final class MissingFilesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\MissingFiles\MissingFiles $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): MissingFilesPinto\MissingFilesReport {
    return new MissingFilesPinto\MissingFilesReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
    );
  }

  public function filtered(): Reports\MissingFiles\MissingFiles {
    return $this->files;
  }

}
