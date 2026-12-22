<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UnusedMedia\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UnusedMedia\Pinto as UnusedMediaPinto;

/**
 * Builds the Unused media page (UnusedMedia).
 *
 * The page lists each media item of a file that nothing references or embeds, and the media type.
 *
 * @internal
 */
final class UnusedMediaController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\UnusedMedia\UnusedMedia $media,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): UnusedMediaPinto\UnusedMediaReport {
    return new UnusedMediaPinto\UnusedMediaReport(
      entries: fn(): iterable => $this->table->entries($this->media, $propsFilter),
      table: $this->table,
    );
  }

  public function filtered(): Reports\UnusedMedia\UnusedMedia {
    return $this->media;
  }

}
