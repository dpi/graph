<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

/**
 * The page object of a report, with a page of the report entries.
 *
 * FileReportControllerBase::report() builds the object.
 *
 * @internal
 */
interface FileReportPageInterface {

  /**
   * Renders the report page.
   *
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(): array;

}
