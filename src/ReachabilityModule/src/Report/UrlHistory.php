<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\reachability\Fetch\FetchState;

/**
 * The fetches of one URL in one report (UrlHistories), with the fetch state of the report use.
 *
 * @internal
 */
final readonly class UrlHistory {

  /**
   * @param string $url
   *   The canonical URL.
   * @param string $hash
   *   The hash of the URL, the key of the URL table.
   * @param string $host
   *   The host of the URL, lower case and without `www.`.
   * @param int $created
   *   When a sync first found the URL, as a Unix timestamp.
   * @param \Drupal\reachability\Report\ReachabilityReport $report
   *   The report, whose use the fetches checked.
   * @param \Drupal\reachability\Fetch\FetchState|null $state
   *   The fetch state of the report use, or NULL when the URL has none yet.
   * @param list<array{fetched: \DateTimeImmutable, status: int, error: string|null, redirects: \Drupal\reachability\Fetch\FetchRedirects}> $fetches
   *   The fetches kept, the latest first.
   * @param \DateTimeImmutable|null $hostFree
   *   When the next fetch from the host may start, or NULL when the host has no state.
   */
  public function __construct(
    public string $url,
    public string $hash,
    public string $host,
    public int $created,
    public ReachabilityReport $report,
    public ?FetchState $state,
    public array $fetches,
    public ?\DateTimeImmutable $hostFree,
  ) {
  }

}
