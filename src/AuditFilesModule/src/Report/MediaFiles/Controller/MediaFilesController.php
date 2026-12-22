<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MediaFiles\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MediaFiles\Pinto as MediaFilesPinto;

/**
 * Builds the Media files page (MediaFiles).
 *
 * The page lists each media item whose source is a file entity, and the media type.
 *
 * @internal
 */
final class MediaFilesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\MediaFiles\MediaFiles $media,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): MediaFilesPinto\MediaFilesReport {
    return new MediaFilesPinto\MediaFilesReport(
      entries: fn(): iterable => $this->table->entries($this->media, $propsFilter),
      table: $this->table,
    );
  }

  public function filtered(): Reports\MediaFiles\MediaFiles {
    return $this->media;
  }

}
