<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Pinto;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Drupal\reachability\Report as Reports;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\Asset\Js;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * @internal
 */
#[Css('reachability-report.css')]
#[Js('reachability-report.js')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
  new Slot(name: 'templates', fillValueFromThemeObjectClassPropertyWhenEmpty: 'templates'),
])]
final class MediaReport implements Reports\ReportPageInterface, RefinableCacheableDependencyInterface {

  use DrupalInvokableSlotsTrait;
  use StringTranslationTrait;

  /**
   * The table of the URLs on the page.
   *
   * @var array<string, mixed>
   */
  public readonly array $table;

  /**
   * The pager of the URLs.
   *
   * @var array<string, mixed>
   */
  public readonly array $pager;

  /**
   * The templates of the panels that load (UrlReportTable::panelTemplates()).
   *
   * @var array<string, mixed>
   */
  public readonly array $templates;

  /**
   * @param \Closure(): iterable<\Drupal\reachability\Report\UrlEntry> $entries
   *   The page of URLs, in URL order.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats when each URL was last fetched.
   * @param \DateTimeImmutable $now
   *   The time of the request, for how long ago each URL was last fetched.
   * @param bool $filtered
   *   Whether a filter selects the URLs, for the text of an empty table.
   * @param bool $revisions
   *   Whether the table has the Revisions column (UrlReportTable::showsRevisions()).
   * @param \Closure(\Drupal\reachability\Report\UrlEntry): (\Drupal\reachability\Report\UsedByCount|null)|null $uses
   *   Counts what uses a URL as media, or NULL to count the origins of the URL.
   * @param array<string, mixed> $templates
   *   The templates of the panels that load (UrlReportTable::panelTemplates()).
   */
  public function __construct(
    \Closure $entries,
    DateFormatterInterface $dateFormatter,
    \DateTimeImmutable $now,
    bool $filtered = FALSE,
    bool $revisions = TRUE,
    ?\Closure $uses = NULL,
    array $templates = [],
  ) {
    $rows = [];
    foreach ($entries() as $entry) {
      $count = $uses === NULL ? NULL : $uses($entry);
      $rows[] = [
        Reports\UrlReportTable::lastStatus($entry),
        Reports\UrlReportTable::url($entry, graph: FALSE),
        Reports\UrlReportTable::mediaItems($entry),
        Reports\UrlReportTable::text($entry->provider),
        ...($revisions ? [Reports\UrlReportTable::revisions($entry->revisions)] : []),
        Reports\UrlReportTable::lastFetched($entry, $dateFormatter, $now),
        Reports\UrlReportTable::count(Reports\ReachabilityReport::Media, $entry, $count?->uses),
      ];
      $rows[] = Reports\UrlReportTable::panels(Reports\ReachabilityReport::Media, $entry, $revisions, $count?->rows);
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['reachability-report']],
      '#header' => Reports\UrlReportTable::header(Reports\ReachabilityReport::Media, $revisions),
      '#rows' => $rows,
      '#empty' => $filtered ? $this->t('No URL matches the filter.') : $this->t('No remote media is of a URL of another site.'),
    ];
    $this->pager = ['#type' => 'pager'];
    $this->templates = $templates;
    // A sync changes the URLs without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}
