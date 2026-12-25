<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\Database\Connection;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchState;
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
   * Gets a URL of a report by hash.
   *
   * @return string|null
   *   The URL, or NULL when the URL table does not have the URL, or the URL does not have the use of the report.
   */
  public function url(string $hash, ReachabilityReport $report): ?string {
    $url = $this->database->select(TrackedUrls::TABLE, 'u')
      ->fields('u', ['url'])
      ->condition('url_hash', $hash)
      ->condition($report->column(), 1)
      ->execute()
      ?->fetchField();

    return \is_string($url) ? $url : NULL;
  }

  /**
   * Gets a URL of a report by hash, with the id of the remote node of the URL.
   *
   * @return \Drupal\reachability\Report\ReportUrl|null
   *   The URL, or NULL when the URL table does not have the URL, or the URL does not have the use of the report.
   */
  public function reportUrl(string $hash, ReachabilityReport $report): ?ReportUrl {
    $url = $this->url($hash, $report);

    return $url === NULL ? NULL : new ReportUrl(
      report: $report,
      hash: $hash,
      url: $url,
      remote: $this->graphUrls->resolve($url)[1] ?? NULL,
    );
  }

  /**
   * Gets the origins of a URL that have the use of a report, such as the media items of the URL.
   *
   * @return list<string>
   *   The node ids of the origins, in order.
   */
  public function origins(string $hash, ReachabilityReport $report): array {
    $origins = $this->database->select(TrackedUrls::ORIGIN_TABLE, 'o')
      ->fields('o', ['origin'])
      ->condition('url_hash', $hash)
      ->condition($report->column(), 1)
      ->orderBy('origin')
      ->execute()
      ?->fetchCol() ?? [];

    return \array_filter($origins, \is_scalar(...))
      |> (static fn(array $origins): array => \array_map(\strval(...), $origins))
      |> \array_values(...);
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
   * Gets the fetch state of the latest fetch of a URL, of the uses of some reports.
   *
   * A state of a fetch that ended later comes first, and a state without a fetch last.
   *
   * @param string $hash
   *   The hash of the URL.
   * @param list<\Drupal\reachability\Report\ReachabilityReport> $reports
   *   The reports, whose uses are read.
   *
   * @return \Drupal\reachability\Fetch\FetchState|null
   *   The state, or NULL when the URL has no fetch state of the uses.
   */
  public function latest(string $hash, array $reports): ?FetchState {
    $latest = NULL;
    foreach ($reports as $report) {
      $state = $this->fetches->state($hash, $report->kind());
      if ($state !== NULL && ($latest === NULL || ($state->lastFetched ?? -1) > ($latest->lastFetched ?? -1))) {
        $latest = $state;
      }
    }

    return $latest;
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
