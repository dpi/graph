<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingMedia\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MissingMedia\Pinto as MissingMediaPinto;

/**
 * Builds the Missing media page (MissingMedia).
 *
 * The page lists each reference or embed of a media item that does not exist.
 *
 * @internal
 */
final class MissingMediaController extends Reports\Controller\FileReportControllerBase {

  /**
   * The entries are references to media that does not exist, not nodes. So the page has no props filter.
   */
  public const PROPS_FILTER = FALSE;

  public function __construct(
    private readonly Reports\MissingMedia\MissingMedia $media,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): MissingMediaPinto\MissingMediaReport {
    return new MissingMediaPinto\MissingMediaReport(
      entries: fn(): iterable => $this->table->entries($this->media, $propsFilter),
      table: $this->table,
    );
  }

  public function filtered(): Reports\MissingMedia\MissingMedia {
    return $this->media;
  }

}
