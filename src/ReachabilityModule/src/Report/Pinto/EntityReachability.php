<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Pinto;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Drupal\reachability\Report as Reports;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;

/**
 * @internal
 */
#[Css('reachability-report.css')]
#[Slots(method: 'create', bindPromotedProperties: TRUE)]
final class EntityReachability {

  use DrupalInvokableSlotsTrait;

  /**
   * @param array<string, mixed> $table
   *   The table of the URLs.
   */
  private function __construct(
    public readonly array $table,
  ) {
  }

  /**
   * Creates the table of the URLs of other sites that an entity uses.
   *
   * @param list<\Drupal\reachability\Report\EntityUrl> $urls
   *   The URLs.
   * @param \Closure(\Drupal\reachability\Report\EntityUrl): array<string, mixed> $path
   *   Builds how the entity uses a URL.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats when each URL was last fetched.
   * @param \DateTimeImmutable $now
   *   The time of the request.
   */
  public static function create(array $urls, \Closure $path, DateFormatterInterface $dateFormatter, \DateTimeImmutable $now): self {
    $rows = [];
    foreach ($urls as $url) {
      $rows[] = [
        Reports\UrlReportTable::url($url->entry),
        Reports\UrlReportTable::revisions($url->entry->revisions),
        $url->tracked ? Reports\UrlReportTable::status($url->entry) : Reports\UrlReportTable::text(new TranslatableMarkup('Not tracked yet')),
        Reports\UrlReportTable::fetched($url->entry, $dateFormatter, $now),
        // Clipped the same as the URL, so both have the same width.
        ['data' => $path($url), 'class' => ['reachability-clip']],
        $url->tracked ? Reports\UrlReportTable::history($url->report, $url->entry) : ['data' => []],
      ];
    }

    return new self(table: [
      '#type' => 'table',
      '#attributes' => ['class' => ['reachability-report']],
      '#attached' => ['library' => [Reports\UrlReportTable::DIALOG_LIBRARY]],
      '#header' => [
        new TranslatableMarkup('URL'),
        new TranslatableMarkup('Revisions'),
        new TranslatableMarkup('Status'),
        new TranslatableMarkup('Last fetched'),
        new TranslatableMarkup('Path'),
        Reports\UrlReportTable::historyHeader(),
      ],
      '#rows' => $rows,
      '#empty' => new TranslatableMarkup('No links to other sites.'),
      // A sync or a fetch changes the URLs without invalidating a cache tag.
      '#cache' => ['max-age' => 0],
    ]);
  }

}
