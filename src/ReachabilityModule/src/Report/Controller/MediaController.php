<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Usage\UsageCounter;
use Drupal\reachability\Report as Reports;
use Psr\Log\LoggerInterface;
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
    #[Autowire(service: 'logger.channel.reachability')]
    private readonly LoggerInterface $logger,
    #[Autowire('%graph.default_connection%')]
    private readonly ?string $defaultConnection = NULL,
  ) {
  }

  public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\Pinto\MediaReport {
    $entries = $this->table->entries(self::REPORT, $filter);
    $uses = $this->defaultConnection === NULL ? NULL : $this->uses($entries);

    return new Reports\Pinto\MediaReport(
      entries: static fn(): iterable => $entries,
      dateFormatter: $this->dateFormatter,
      now: \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime()),
      filtered: !$filter->isEmpty(),
      revisions: $this->table->showsRevisions(self::REPORT, $filter),
      uses: $uses === NULL ? NULL : static fn(Reports\UrlEntry $entry): ?int => $uses[$entry] ?? NULL,
      templates: $this->table->panelTemplates(),
    );
  }

  /**
   * Counts what uses the media items of each URL of the page, each with the preset of the media item.
   *
   * The counts are read before the table is built, so every row of the page has the same kind of count.
   *
   * @phpstan-param iterable<\Drupal\reachability\Report\UrlEntry> $entries
   *
   * @return \WeakMap<\Drupal\reachability\Report\UrlEntry, int>|null
   *   The counts, keyed by URL. NULL when the graph cannot be read, such as a graph never built, which has no schema.
   *   The report then counts the media items of each URL, and the error is logged.
   */
  private function uses(iterable $entries): ?\WeakMap {
    /** @var \WeakMap<\Drupal\reachability\Report\UrlEntry, int> $uses */
    $uses = new \WeakMap();
    try {
      foreach ($entries as $entry) {
        $count = 0;
        foreach ($entry->origins as $origin) {
          if ($origin->node !== NULL) {
            $count += $this->counter->usedBy($origin->node, $this->presets->for($origin->node));
          }
        }
        $uses[$entry] = $count;
      }
    }
    catch (\Exception $e) {
      $this->logger->warning('The Media report could not read the graph: @message', ['@message' => $e->getMessage()]);

      return NULL;
    }

    return $uses;
  }

}
