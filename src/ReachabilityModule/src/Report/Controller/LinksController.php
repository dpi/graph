<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Component\Datetime\TimeInterface;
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
    private readonly TimeInterface $time,
  ) {
  }

  public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\Pinto\LinksReport {
    return new Reports\Pinto\LinksReport(
      entries: fn(): iterable => $this->table->entries(self::REPORT, $filter),
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
      filtered: !$filter->isEmpty(),
      revisions: $this->table->showsRevisions(self::REPORT, $filter),
      templates: $this->table->panelTemplates(),
    );
  }

}
