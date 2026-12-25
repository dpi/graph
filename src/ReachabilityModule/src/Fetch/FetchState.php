<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * The fetch state of one use of a URL: when the last fetch started, the claim, and the last fetch.
 *
 * @internal
 */
final readonly class FetchState {

  /**
   * @param string $host
   *   The host of the URL, lower case and without `www.`.
   * @param int $started
   *   When the last fetch started, as a Unix timestamp, or 0 for a state the sync added: due now.
   * @param int $claimed
   *   When a dispatch claimed the fetch, as a Unix timestamp, or 0 for no claim.
   * @param int|null $lastFetched
   *   When the last fetch ended, as a Unix timestamp, or NULL before the first fetch.
   * @param int|null $lastStatus
   *   The HTTP status of the last fetch, 0 for no response, or NULL before the first fetch.
   * @param \Drupal\reachability\Fetch\FetchRedirects $lastRedirects
   *   The redirects that the last fetch followed, in order. There is no redirect before the first fetch, or when the
   *   last fetch followed no redirect.
   * @param string|null $lastFinalUrlHash
   *   The hash of the final URL of the last fetch, or NULL when the last fetch followed no redirect. A tracked URL that
   *   is the final URL has the same hash in the URL table.
   */
  private function __construct(
    public string $host,
    public int $started,
    public int $claimed,
    public ?int $lastFetched,
    public ?int $lastStatus,
    public FetchRedirects $lastRedirects,
    public ?string $lastFinalUrlHash,
  ) {
  }

  /**
   * Creates the state from a row of the fetch state table.
   *
   * @phpstan-param array<mixed> $row
   */
  public static function fromRow(array $row): self {
    $number = static fn(mixed $value): ?int => \is_numeric($value) ? (int) $value : NULL;

    return new self(
      host: \is_scalar($row['host'] ?? NULL) ? (string) $row['host'] : '',
      started: $number($row['started'] ?? NULL) ?? 0,
      claimed: $number($row['claimed'] ?? NULL) ?? 0,
      lastFetched: $number($row['last_fetched'] ?? NULL),
      lastStatus: $number($row['last_status'] ?? NULL),
      lastRedirects: FetchRedirects::fromStored(\is_string($row['last_redirects'] ?? NULL) ? $row['last_redirects'] : NULL),
      lastFinalUrlHash: \is_string($row['last_final_url_hash'] ?? NULL) ? $row['last_final_url_hash'] : NULL,
    );
  }

  /**
   * Checks whether a dispatch claimed the fetch, and the claim has not run out: the fetch is sent or running.
   */
  public function isClaimed(\DateTimeInterface $now): bool {
    return $this->claimed > $now->getTimestamp() - Fetches::CLAIM_TTL;
  }

  /**
   * Estimates when the next fetch starts.
   *
   * The fetch is due one fetch interval after the last fetch started, and starts no sooner than the host is free. A
   * dispatch then sends the fetch, while a worker runs.
   *
   * $interval is the fetch interval, in seconds, and $hostFree is when the host is free, or NULL when the host has no
   * state.
   *
   * @phpstan-param positive-int $interval
   */
  public function next(int $interval, ?\DateTimeInterface $hostFree): \DateTimeImmutable {
    $due = $this->started === 0 ? 0 : $this->started + $interval;

    return \DateTimeImmutable::createFromTimestamp(\max($due, $hostFree?->getTimestamp() ?? 0));
  }

}
