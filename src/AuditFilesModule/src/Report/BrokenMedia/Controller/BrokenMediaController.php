<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\BrokenMedia\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\BrokenMedia\Pinto as BrokenMediaPinto;

/**
 * Builds the Broken media page (BrokenMedia).
 *
 * The page lists each media item whose file is not there, and the problem.
 *
 * @internal
 */
final class BrokenMediaController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\BrokenMedia\BrokenMedia $media,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): BrokenMediaPinto\BrokenMediaReport {
    return new BrokenMediaPinto\BrokenMediaReport(
      entries: fn(): iterable => $this->table->entries($this->media, $propsFilter),
      table: $this->table,
    );
  }

  public function filtered(): Reports\BrokenMedia\BrokenMedia {
    return $this->media;
  }

}
