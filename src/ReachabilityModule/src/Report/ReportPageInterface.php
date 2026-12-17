<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

/**
 * The page object of a report, with a page of the URLs of the report.
 *
 * ReportControllerBase::report() builds the object.
 *
 * @internal
 */
interface ReportPageInterface {

  /**
   * Renders the report page.
   *
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(): array;

}
