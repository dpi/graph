<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Pinto;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Drupal\reachability\Report as Reports;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\Slots\Slot;

/**
 * The Links page (reachability_links).
 *
 * The page lists the URLs of other sites that content links to. The table has each URL, the status of the last fetch,
 * the host, the provider, the time of the last fetch, and the content that links to the URL, then the pager.
 *
 * @internal
 */
#[Css('reachability-report.css')]
#[Slots(slots: [
  new Slot(name: 'table', fillValueFromThemeObjectClassPropertyWhenEmpty: 'table'),
  new Slot(name: 'pager', fillValueFromThemeObjectClassPropertyWhenEmpty: 'pager'),
])]
final class LinksReport implements Reports\ReportPageInterface, RefinableCacheableDependencyInterface {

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
   * @param bool $filtered
   *   Whether a filter selects the URLs, for the text of an empty table.
   */
  public function __construct(
    \Closure $entries,
    DateFormatterInterface $dateFormatter,
    bool $filtered = FALSE,
  ) {
    $rows = [];
    foreach ($entries() as $entry) {
      $rows[] = [
        Reports\UrlReportTable::url($entry),
        Reports\UrlReportTable::status($entry),
        Reports\UrlReportTable::text($entry->host),
        Reports\UrlReportTable::text($entry->provider),
        Reports\UrlReportTable::text($entry->fetched === NULL ? '' : $dateFormatter->format($entry->fetched, 'short')),
        Reports\UrlReportTable::origins($entry->origins),
      ];
    }
    $this->table = [
      '#type' => 'table',
      '#attributes' => ['class' => ['reachability-report']],
      '#header' => Reports\UrlReportTable::header(Reports\ReachabilityReport::Links),
      '#rows' => $rows,
      '#empty' => $filtered ? $this->t('No URL matches the filter.') : $this->t('No content links to a URL of another site.'),
    ];
    $this->pager = ['#type' => 'pager'];
    // A sync changes the URLs without invalidating a cache tag.
    $this->mergeCacheMaxAge(0);
  }

}
