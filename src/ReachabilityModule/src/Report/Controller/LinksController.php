<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\reachability\Report as Reports;

/**
 * Builds the Links page (ReachabilityReport::Links).
 *
 * The page lists the URLs of other sites that content links to.
 *
 * @internal
 */
final class LinksController extends ReportControllerBase {

  public const Reports\ReachabilityReport REPORT = Reports\ReachabilityReport::Links;

  public function __construct(
    private readonly Reports\UrlReportTable $table,
    private readonly DateFormatterInterface $dateFormatter,
  ) {
  }

  public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\Pinto\LinksReport {
    return new Reports\Pinto\LinksReport(
      entries: fn(): iterable => $this->table->entries(self::REPORT, $filter),
      dateFormatter: $this->dateFormatter,
      filtered: !$filter->isEmpty(),
    );
  }

}
