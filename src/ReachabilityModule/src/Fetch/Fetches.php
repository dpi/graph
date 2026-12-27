<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

use Drupal\Core\Database\Connection;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrls;

/**
 * Reads and writes the fetches of each URL, and the fetch states of each URL: when a fetch is due, and its claim.
 *
 * - A URL has a fetch state for each of its uses (FetchKind): a link is
 *   fetched as a page, and remote media through its oEmbed endpoint. A URL
 *   that is both has two fetch states, each with its own fetches.
 * - Each fetch is a row of TABLE, keyed by the hash of the URL and the kind.
 * - Each fetch state is a row of STATE_TABLE, keyed by the hash of the URL
 *   and the kind: when the last fetch started (`started`, 0 for a state the
 *   sync added), when a dispatch claimed the fetch (`claimed`, 0 for no
 *   claim), and the last fetch.
 * - A fetch is due one fetch interval after `started`, with the interval read
 *   at each use, so a new interval applies at once to every URL.
 * - A claim lasts CLAIM_TTL. A fetch starts only with its claim, and the start
 *   sets `started`, so a URL is never fetched twice the same way within the
 *   fetch interval.
 * - Only the URL table, TABLE and STATE_TABLE are read, never the graph.
 *
 * @internal
 */
final readonly class Fetches {

  /**
   * The table of the fetches of each URL.
   */
  public const TABLE = 'reachability_fetch';

  /**
   * The table of the fetch state of each URL.
   */
  public const STATE_TABLE = 'reachability_fetch_state';

  /**
   * How long a claim lasts, in seconds.
   *
   * A fetch message handled later is skipped, and the URL can be claimed again. Long enough for a worker handling the
   * fetches one at a time to get through the most fetches a dispatch claims, each up to the timeout of a fetch.
   */
  public const CLAIM_TTL = 900;

  /**
   * How many rows one query reads or deletes.
   */
  private const CHUNK = 1000;

  public function __construct(
    private Connection $database,
    private FetchHosts $hosts,
    private GraphUrls $graphUrls,
  ) {
  }

  /**
   * Adds a fetch state of one kind to URLs, each due now, and marks the host of each URL due.
   *
   * A state of the kind left without its URL is replaced, so the URL starts again. $hosts has the host of each URL,
   * keyed by the hash of the URL.
   *
   * @phpstan-param array<string, string> $hosts
   */
  public function track(FetchKind $kind, array $hosts): void {
    foreach (\array_chunk($hosts, self::CHUNK, TRUE) as $chunk) {
      $hashes = \array_map(\strval(...), \array_keys($chunk));
      $this->database->delete(self::STATE_TABLE)->condition('url_hash', $hashes, 'IN')->condition('kind', $kind->value)->execute();
      $query = $this->database->insert(self::STATE_TABLE)->fields(['url_hash', 'kind', 'host', 'started', 'claimed']);
      foreach ($chunk as $hash => $host) {
        $query->values([(string) $hash, $kind->value, $host, 0, 0]);
      }
      $query->execute();
      $this->hosts->markDue(\array_values(\array_unique($chunk)));
    }
  }

  /**
   * Makes the fetch states follow the uses of each URL, or of the URLs with $hashes.
   *
   * - A URL with a use and no fetch state of the use gets one, due now, such
   *   as a link that became remote media too, or a URL whose state was lost.
   * - A fetch state of a use the URL no longer has is removed, with its
   *   fetches, as is a fetch state without its URL.
   *
   * @phpstan-param list<string>|null $hashes
   *
   * @return array{int<0, max>, int<0, max>}
   *   The number of fetch states added, and removed.
   */
  public function syncStates(?array $hashes = NULL): array {
    $added = 0;
    $removed = 0;
    foreach ($hashes === NULL ? [NULL] : \array_chunk($hashes, self::CHUNK) as $chunk) {
      [$chunkAdded, $chunkRemoved] = $this->syncStatesOf($chunk);
      $added += $chunkAdded;
      $removed += $chunkRemoved;
    }

    return [$added, $removed];
  }

  /**
   * Makes the fetch states follow the uses of each URL, or of the URLs of one chunk of hashes.
   *
   * @phpstan-param list<string>|null $hashes
   *
   * @return array{int<0, max>, int<0, max>}
   *   The number of fetch states added, and removed.
   */
  private function syncStatesOf(?array $hashes): array {
    $added = 0;
    $removed = 0;
    foreach (FetchKind::cases() as $kind) {
      do {
        $query = $this->database->select(TrackedUrls::TABLE, 'u')->fields('u', ['url_hash', 'host'])->condition('u.' . $kind->column(), 1);
        $query->leftJoin(self::STATE_TABLE, 's', '[s].[url_hash] = [u].[url_hash] AND [s].[kind] = :kind', [':kind' => $kind->value]);
        if ($hashes !== NULL) {
          $query->condition('u.url_hash', $hashes, 'IN');
        }
        $hosts = [];
        foreach ($query->isNull('s.url_hash')->range(0, self::CHUNK)->execute()?->fetchAllKeyed() ?? [] as $hash => $host) {
          $hosts[(string) $hash] = (string) $host;
        }
        $this->track($kind, $hosts);
        $added += \count($hosts);
      } while (\count($hosts) === self::CHUNK);

      do {
        $query = $this->database->select(self::STATE_TABLE, 's')->fields('s', ['url_hash'])->condition('s.kind', $kind->value);
        $query->leftJoin(TrackedUrls::TABLE, 'u', '[u].[url_hash] = [s].[url_hash]');
        $query->condition($query->orConditionGroup()->isNull('u.url_hash')->condition('u.' . $kind->column(), 0));
        if ($hashes !== NULL) {
          $query->condition('s.url_hash', $hashes, 'IN');
        }
        $stale = \array_values(\array_map(\strval(...), $query->range(0, self::CHUNK)->execute()?->fetchCol() ?? []));
        if ($stale !== []) {
          $this->database->delete(self::TABLE)->condition('url_hash', $stale, 'IN')->condition('kind', $kind->value)->execute();
          $this->database->delete(self::STATE_TABLE)->condition('url_hash', $stale, 'IN')->condition('kind', $kind->value)->execute();
        }
        $removed += \count($stale);
      } while (\count($stale) === self::CHUNK);
    }

    return [$added, $removed];
  }

  /**
   * Counts the fetches with a claim that has not run out, of either kind.
   *
   * @phpstan-return int<0, max>
   */
  public function claimedCount(\DateTimeInterface $now): int {
    $count = $this->database->select(self::STATE_TABLE, 's')
      ->condition('claimed', self::claimedSince($now), '>')
      ->countQuery()
      ->execute()
      ?->fetchField();

    return \is_numeric($count) ? \max(0, (int) $count) : 0;
  }

  /**
   * Claims the fetch of a host due first, of either kind, unless the fetch has a claim that has not run out.
   *
   * $now is the claim, and $interval is the fetch interval, in seconds.
   *
   * @phpstan-param positive-int $interval
   *
   * @return \Drupal\reachability\Fetch\ClaimedFetch|null
   *   The claimed fetch, or NULL when no fetch of the host is due.
   */
  public function claim(string $host, \DateTimeInterface $now, int $interval): ?ClaimedFetch {
    $row = $this->database->select(self::STATE_TABLE, 's')
      ->fields('s', ['url_hash', 'kind'])
      ->condition('host', $host)
      ->condition('started', $now->getTimestamp() - $interval, '<=')
      ->condition('claimed', self::claimedSince($now), '<=')
      ->orderBy('started')
      ->orderBy('kind')
      ->range(0, 1)
      ->execute()
      ?->fetchAssoc();
    $kind = \is_array($row) && \is_string($row['kind'] ?? NULL) ? FetchKind::tryFrom($row['kind']) : NULL;
    if ($kind === NULL || !\is_string($row['url_hash'] ?? NULL)) {
      return NULL;
    }

    $claimed = $this->database->update(self::STATE_TABLE)
      ->fields(['claimed' => $now->getTimestamp()])
      ->condition('url_hash', $row['url_hash'])
      ->condition('kind', $kind->value)
      ->condition('claimed', self::claimedSince($now), '<=')
      ->execute();

    return (int) $claimed > 0 ? ClaimedFetch::of($row['url_hash'], $kind) : NULL;
  }

  /**
   * Gets the earliest last start of the host's fetch states, of either kind: the start of the fetch due first.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL when the host has no URL. A state the sync added started at the Unix epoch.
   */
  public function firstStarted(string $host): ?\DateTimeImmutable {
    $query = $this->database->select(self::STATE_TABLE, 's')->condition('host', $host);
    $query->addExpression('MIN([started])', 'first_started');
    $started = $query->execute()?->fetchField();

    return \is_numeric($started) ? \DateTimeImmutable::createFromTimestamp((int) $started) : NULL;
  }

  /**
   * Starts a claimed fetch: ends the claim, and records the start, so the next fetch is due one fetch interval on.
   *
   * Nothing starts when the claim is not the claim of the fetch, or ran out: the message is a duplicate, a retry, or
   * late, or the sync removed the URL or its use. $claimed is the claim of the fetch message.
   */
  public function start(string $hash, FetchKind $kind, \DateTimeInterface $claimed, \DateTimeInterface $now): ?StartedFetch {
    if ($claimed->getTimestamp() <= self::claimedSince($now)) {
      return NULL;
    }
    $started = $this->database->update(self::STATE_TABLE)
      ->fields([
        'claimed' => 0,
        'started' => $now->getTimestamp(),
      ])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->condition('claimed', $claimed->getTimestamp())
      ->execute();
    if ((int) $started === 0) {
      return NULL;
    }

    $row = $this->database->select(TrackedUrls::TABLE, 'u')
      ->fields('u', ['url_hash', 'url', 'host'])
      ->condition('url_hash', $hash)
      ->execute()
      ?->fetchAssoc();

    return \is_array($row) ? StartedFetch::fromRow($row, $kind) : NULL;
  }

  /**
   * Gets when the next fetch of a URL of one kind is due: one fetch interval after the last fetch started.
   *
   * $interval is the fetch interval, in seconds.
   *
   * @phpstan-param positive-int $interval
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL when the URL has no fetch state of the kind. A state the sync added is due at the Unix epoch.
   *
   * @phpstan-impure
   */
  public function due(string $hash, FetchKind $kind, int $interval): ?\DateTimeImmutable {
    $started = $this->database->select(self::STATE_TABLE, 's')
      ->fields('s', ['started'])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->execute()
      ?->fetchField();
    if (!\is_numeric($started)) {
      return NULL;
    }

    return \DateTimeImmutable::createFromTimestamp((int) $started === 0 ? 0 : (int) $started + $interval);
  }

  /**
   * Reads the fetch state of a URL of one kind.
   *
   * @return \Drupal\reachability\Fetch\FetchState|null
   *   The state, or NULL when the URL has no fetch state of the kind.
   *
   * @phpstan-impure
   */
  public function state(string $hash, FetchKind $kind): ?FetchState {
    $row = $this->database->select(self::STATE_TABLE, 's')
      ->fields('s', ['host', 'started', 'claimed', 'last_fetched', 'last_status', 'last_redirects', 'last_final_url_hash'])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->execute()
      ?->fetchAssoc();

    return \is_array($row) ? FetchState::fromRow($row) : NULL;
  }

  /**
   * Records a fetch of a URL, and removes the oldest fetches of the URL of the kind past a number.
   *
   * The time, status and redirects of the fetch are also the last fetch of the fetch state, in STATE_TABLE, so a report
   * reads one row of each URL, not the fetches. A fetch of a URL or use the sync removed while the fetch ran is not
   * recorded. The redirects are a JSON list (FetchRedirects::toStored()), or NULL when the fetch followed no redirect.
   * Each redirect of the list has the URL, the status and the time.
   *
   * The fetch state also has the hash of the final URL (GraphUrls::hash()). A tracked URL that is the final URL has
   * the same hash in the URL table. So a query can match the URLs that redirect to the same URL, or to a tracked URL.
   * The hash is NULL when the fetch followed no redirect.
   *
   * $keep is how many fetches of the URL of the kind are kept, or 0 to keep every fetch. $manual is TRUE when a person
   * asked for the fetch, and FALSE when the schedule ran the fetch. $failure is TRUE when the result counts as a
   * failure.
   *
   * @phpstan-param int<0, max> $keep
   */
  public function record(string $hash, FetchKind $kind, FetchResult $result, \DateTimeInterface $fetched, int $keep, bool $manual = FALSE, bool $failure = FALSE): void {
    $redirects = $result->redirects->toStored();
    $final = $result->redirects->finalUrl();
    $updated = $this->database->update(self::STATE_TABLE)
      ->fields([
        'last_fetched' => $fetched->getTimestamp(),
        'last_status' => $result->status,
        'last_redirects' => $redirects,
        'last_final_url_hash' => $final === NULL ? NULL : $this->graphUrls->hash($final),
      ])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->execute();
    if ((int) $updated === 0) {
      return;
    }
    $this->database->insert(self::TABLE)->fields([
      'url_hash' => $hash,
      'kind' => $kind->value,
      'fetched' => $fetched->getTimestamp(),
      'status' => $result->status,
      'error' => $result->error,
      'redirects' => $redirects,
      'manual' => (int) $manual,
      'failure' => (int) $failure,
    ])->execute();
    if ($keep === 0) {
      return;
    }

    $old = $this->database->select(self::TABLE, 'f')
      ->fields('f', ['id'])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->orderBy('fetched', 'DESC')
      ->orderBy('id', 'DESC')
      ->range($keep, self::CHUNK)
      ->execute()
      ?->fetchCol() ?? [];
    if ($old !== []) {
      $this->database->delete(self::TABLE)->condition('id', $old, 'IN')->execute();
    }
  }

  /**
   * Removes the fetches made before a time.
   *
   * @phpstan-return int<0, max>
   */
  public function removeBefore(\DateTimeInterface $before): int {
    return \max(0, (int) $this->database->delete(self::TABLE)->condition('fetched', $before->getTimestamp(), '<')->execute());
  }

  /**
   * Reads the fetches of a URL of one kind, the latest first.
   *
   * @phpstan-return list<array{fetched: \DateTimeImmutable, status: int, error: string|null, redirects: \Drupal\reachability\Fetch\FetchRedirects}>
   */
  public function history(string $hash, FetchKind $kind): array {
    $rows = $this->database->select(self::TABLE, 'f')
      ->fields('f', ['fetched', 'status', 'error', 'redirects'])
      ->condition('url_hash', $hash)
      ->condition('kind', $kind->value)
      ->orderBy('fetched', 'DESC')
      ->orderBy('id', 'DESC')
      ->execute();
    $fetches = [];
    foreach ($rows ?? [] as $row) {
      $fetches[] = [
        'fetched' => \DateTimeImmutable::createFromTimestamp((int) $row->fetched),
        'status' => (int) $row->status,
        'error' => $row->error === NULL ? NULL : (string) $row->error,
        'redirects' => FetchRedirects::fromStored(\is_string($row->redirects) ? $row->redirects : NULL),
      ];
    }

    return $fetches;
  }

  /**
   * Gets the Unix timestamp a claim must be later than to hold: claims at or before it ran out.
   */
  private static function claimedSince(\DateTimeInterface $now): int {
    return $now->getTimestamp() - self::CLAIM_TTL;
  }

}
