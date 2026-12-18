<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\reachability\Report as Reports;

/**
 * Builds the Media page (ReachabilityReport::Media).
 *
 * The page lists the URLs of other sites that remote media is of.
 *
 * @internal
 */
final class MediaController extends ReportControllerBase {

  public const Reports\ReachabilityReport REPORT = Reports\ReachabilityReport::Media;

  public function __construct(
    private readonly Reports\UrlReportTable $table,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {
  }

  public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\Pinto\MediaReport {
    return new Reports\Pinto\MediaReport(
      entries: fn(): iterable => $this->table->entries(self::REPORT, $filter),
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
      filtered: !$filter->isEmpty(),
    );
  }

}
