<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Usage\UsageCounter;
use Drupal\reachability\Report as Reports;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the Media page (ReachabilityReport::Media).
 *
 * @internal
 */
final class MediaController extends ReportControllerBase {

  public const Reports\ReachabilityReport REPORT = Reports\ReachabilityReport::Media;

  public function __construct(
    private readonly Reports\UrlReportTable $table,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
    private readonly UsageCounter $counter,
    private readonly GraphPresets $presets,
    #[Autowire('%graph.default_connection%')]
    private readonly ?string $defaultConnection = NULL,
  ) {
  }

  public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\Pinto\MediaReport {
    return new Reports\Pinto\MediaReport(
      entries: fn(): iterable => $this->table->entries(self::REPORT, $filter),
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
      filtered: !$filter->isEmpty(),
      revisions: $this->table->showsRevisions(self::REPORT, $filter),
      uses: $this->defaultConnection === NULL ? NULL : $this->uses(...),
    );
  }

  /**
   * Counts what uses the media items of a URL, each with the preset of the media item.
   */
  private function uses(Reports\UrlEntry $entry): int {
    $count = 0;
    foreach ($entry->origins as $origin) {
      if ($origin->node !== NULL) {
        $count += $this->counter->usedBy($origin->node, $this->presets->for($origin->node));
      }
    }

    return $count;
  }

}
