<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\Database\Connection;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrls;

/**
 * Reads the fetches of one URL of a report.
 *
 * @internal
 */
final readonly class UrlHistories {

  public function __construct(
    private Connection $database,
    private Fetches $fetches,
    private FetchHosts $hosts,
    private GraphUrls $graphUrls,
  ) {
  }

  /**
   * Reads the fetches of a URL of a report.
   *
   * @return \Drupal\reachability\Report\UrlHistory|null
   *   The fetches, or NULL when the URL table does not have the URL, or the URL does not have the use of the report.
   */
  public function get(string $hash, ReachabilityReport $report): ?UrlHistory {
    $row = $this->database->select(TrackedUrls::TABLE, 'u')
      ->fields('u', ['url', 'host', 'created'])
      ->condition('url_hash', $hash)
      ->condition($report->column(), 1)
      ->execute()
      ?->fetchAssoc();
    if (!\is_array($row)) {
      return NULL;
    }
    $text = static fn(mixed $value): string => \is_scalar($value) ? (string) $value : '';
    $host = $text($row['host'] ?? NULL);

    return new UrlHistory(
      url: $text($row['url'] ?? NULL),
      hash: $hash,
      host: $host,
      created: \is_numeric($row['created'] ?? NULL) ? (int) $row['created'] : 0,
      report: $report,
      state: $this->fetches->state($hash, $report->kind()),
      fetches: $this->fetches->history($hash, $report->kind()),
      hostFree: $this->hosts->free($host),
    );
  }

  /**
   * Gets the reports that list a URL.
   *
   * @return list<\Drupal\reachability\Report\ReachabilityReport>
   *   The reports of the uses of the URL, in the order of the cases. Empty when the URL table does not have the URL.
   */
  public function reports(string $hash): array {
    $row = $this->database->select(TrackedUrls::TABLE, 'u')
      ->fields('u', ['link', 'media'])
      ->condition('url_hash', $hash)
      ->execute()
      ?->fetchAssoc();

    return \is_array($row) ? \array_values(\array_filter(ReachabilityReport::cases(), static fn(ReachabilityReport $report): bool => (bool) ($row[$report->column()] ?? FALSE))) : [];
  }

  /**
   * Gets the hash of the URL of a link, as the URL table has the URL.
   *
   * @return string|null
   *   The hash, or NULL for a link that is not a URL of another site.
   */
  public function hash(string $link): ?string {
    return $this->graphUrls->resolve($link)[0]->hash ?? NULL;
  }

}
