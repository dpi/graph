<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\WebformFiles\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\WebformFiles\Pinto as WebformFilesPinto;

/**
 * Builds the Webform files page (WebformFiles).
 *
 * The page lists each file uploaded with a webform submission.
 *
 * @internal
 */
final class WebformFilesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\WebformFiles\WebformFiles $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): WebformFilesPinto\WebformFilesReport {
    return new WebformFilesPinto\WebformFilesReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
      available: $this->files->available(),
    );
  }

  public function filtered(): Reports\WebformFiles\WebformFiles {
    return $this->files;
  }

}
