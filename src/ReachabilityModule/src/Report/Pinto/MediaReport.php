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
   * @param \Closure(): iterable<\Drupal\reachability\Report\UrlEntry> $entries
   *   The page of URLs, in URL order.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats when each URL was last fetched.
   * @param \DateTimeImmutable $now
   *   The time of the request, for how long ago each URL was last fetched.
   * @param bool $filtered
   *   Whether a filter selects the URLs, for the text of an empty table.
   * @param \Closure(\Drupal\reachability\Report\UrlEntry): (int|null)|null $uses
   *   Counts what uses the media items of a URL, or NULL to count the media items.
   */
  public function __construct(
    \Closure $entries,
    DateFormatterInterface $dateFormatter,
    \DateTimeImmutable $now,
    bool $filtered = FALSE,
    ?\Closure $uses = NULL,
  ) {
    $rows = [];
    foreach ($entries() as $entry) {
      $rows[] = [
        Reports\UrlReportTable::url($entry),
        Reports\UrlReportTable::status($entry),
        Reports\UrlReportTable::text($entry->provider),
        Reports\UrlReportTable::fetched($entry, $dateFormatter, $now),
        Reports\UrlReportTable::origins($entry->origins),
        Reports\UrlReportTable::count(Reports\ReachabilityReport::Media, $entry, $uses === NULL ? NULL : $uses($entry)),
        Reports\UrlReportTable::history(Reports\ReachabilityReport::Media, $entry),
      ];
      $rows[] = Reports\UrlReportTable::panel(Reports\ReachabilityReport::Media, $entry);
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['reachability-report']],
      '#attached' => ['library' => [Reports\UrlReportTable::DIALOG_LIBRARY]],
      '#header' => Reports\UrlReportTable::header(Reports\ReachabilityReport::Media),
      '#rows' => $rows,
      '#empty' => $filtered ? $this->t('No URL matches the filter.') : $this->t('No remote media is of a URL of another site.'),
    ];
    $this->pager = ['#type' => 'pager'];
    // A sync changes the URLs without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}
