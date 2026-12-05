<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FileEntities\Controller;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FileEntities\Pinto as FileEntitiesPinto;

/**
 * Builds the File entities page (FileEntities).
 *
 * The page lists each file entity and the `uri`.
 *
 * @internal
 */
final class FileEntitiesController extends Reports\Controller\FileReportControllerBase {

  public function __construct(
    private readonly Reports\FileEntities\FileEntities $files,
    private readonly Reports\FileReportTable $table,
  ) {
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  public function report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter()): FileEntitiesPinto\FileEntitiesReport {
    return new FileEntitiesPinto\FileEntitiesReport(
      entries: fn(): iterable => $this->table->entries($this->files, $propsFilter),
    );
  }

  public function filtered(): Reports\FileEntities\FileEntities {
    return $this->files;
  }

}
