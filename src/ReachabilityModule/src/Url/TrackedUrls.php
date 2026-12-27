<?php

declare(strict_types=1);

namespace Drupal\reachability\Url;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchKind;

/**
 * Reads and writes the URL table.
 *
 * - Each row is a URL (TrackedUrl), keyed by the hash of the URL.
 * - The origins of each URL are rows of ORIGIN_TABLE, indexed by origin.
 * - `origins_hash` fingerprints the origins, uses and revision states of a
 *   URL, so a sync finds changed URLs without reading the origin rows.
 * - `revisions` has the revision states of a URL, and of each origin, as bits
 *   (RevisionStates::bits()).
 * - A sync (UrlSync) records each URL it has seen in SEEN_TABLE.
 * - Writes are batched per CHUNK.
 *
 * @internal
 */
final readonly class TrackedUrls {

  /**
   * The table of the URLs.
   */
  public const TABLE = 'reachability_url';

  /**
   * The table of the origins of each URL.
   */
  public const ORIGIN_TABLE = 'reachability_url_origin';

  /**
   * The table of the URLs a sync has seen, emptied at the end of each sync.
   */
  public const SEEN_TABLE = 'reachability_url_seen';

  /**
   * How many rows one query inserts, updates or deletes.
   */
  private const CHUNK = 1000;

  /**
   * The columns of a URL row that add() writes.
   */
  private const COLUMNS = ['url_hash', 'url', 'host', 'provider', 'created', 'origins_hash', 'link', 'media', 'revisions'];

  /**
   * The columns of an origin row.
   */
  private const ORIGIN_COLUMNS = ['url_hash', 'origin', 'link', 'media', 'revisions'];

  public function __construct(
    private Connection $database,
    private TimeInterface $time,
    private Fetches $fetches,
  ) {
  }

  /**
   * Gets the origin fingerprints of tracked URLs.
   *
   * @phpstan-param list<string> $hashes
   *
   * @return array<string, string>
   *   The fingerprint of the origins of each URL (TrackedUrl::fingerprint()), keyed by the hash of the URL. A URL that
   *   is not tracked is left out.
   */
  public function fingerprints(array $hashes): array {
    $fingerprints = [];
    foreach (\array_chunk($hashes, self::CHUNK) as $chunk) {
      $rows = $this->database->select(self::TABLE, 'u')->fields('u', ['url_hash', 'origins_hash'])->condition('url_hash', $chunk, 'IN')->execute()?->fetchAllKeyed() ?? [];
      foreach ($rows as $hash => $fingerprint) {
        $fingerprints[(string) $hash] = (string) $fingerprint;
      }
    }

    return $fingerprints;
  }

  /**
   * Reads tracked URLs with the origins and uses of each URL.
   *
   * @phpstan-param list<string> $hashes
   *
   * @return array<string, \Drupal\reachability\Url\TrackedUrl>
   *   The URLs, keyed by hash. A URL that is not tracked is left out.
   */
  public function withOrigins(array $hashes): array {
    $urls = [];
    foreach (\array_chunk($hashes, self::CHUNK) as $chunk) {
      $origins = [];
      $originUses = [];
      $originRevisions = [];
      $rows = $this->database->select(self::ORIGIN_TABLE, 'o')->fields('o', ['url_hash', 'origin', 'link', 'media', 'revisions'])->condition('url_hash', $chunk, 'IN')->execute();
      foreach ($rows ?? [] as $row) {
        $hash = (string) $row->url_hash;
        $origin = (string) $row->origin;
        $origins[$hash][] = $origin;
        $originRevisions[$hash][$origin] = (int) $row->revisions;
        $use = ($row->link ? TrackedUrl::LINK : 0) | ($row->media ? TrackedUrl::MEDIA : 0);
        if ($use === TrackedUrl::MEDIA || $use === (TrackedUrl::LINK | TrackedUrl::MEDIA)) {
          $originUses[$hash][$origin] = $use;
        }
      }
      $rows = $this->database->select(self::TABLE, 'u')->fields('u', ['url', 'url_hash', 'host', 'provider', 'link', 'media', 'revisions'])->condition('url_hash', $chunk, 'IN')->execute();
      foreach ($rows ?? [] as $row) {
        $url = TrackedUrl::fromRow((array) $row);
        $sorted = $originUses[$url->hash] ?? [];
        \ksort($sorted, \SORT_STRING);
        $urlOrigins = $origins[$url->hash] ?? [];
        \sort($urlOrigins, \SORT_STRING);
        $urls[$url->hash] = $url->withOrigins($urlOrigins)->withUses($url->link, $url->media, $sorted)->withRevisions($url->revisions, $originRevisions[$url->hash] ?? []);
      }
    }

    return $urls;
  }

  /**
   * Runs writes in one transaction, so a reader never sees part of a sync, and returns what the writes return.
   *
   * @phpstan-param \Closure(): T $writes
   * @phpstan-return T
   *
   * @template T
   */
  public function transaction(\Closure $writes): mixed {
    $transaction = $this->database->startTransaction();
    try {
      return $writes();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
  }

  /**
   * Adds URLs, with the current time as `created`, the origins of each URL, and a fetch state of each use due now.
   *
   * The fetch states (`started` 0) make each new URL due for a fetch of each of its uses, a link and remote media,
   * and the host of the URL due (Fetches::track()).
   *
   * The URLs must not be tracked yet: a URL that is tracked already fails the unique key.
   *
   * @phpstan-param iterable<\Drupal\reachability\Url\TrackedUrl> $urls
   * @phpstan-return int<0, max>
   */
  public function add(iterable $urls): int {
    $created = $this->time->getCurrentTime();
    $rows = [];
    $origins = [];
    $added = 0;
    foreach ($urls as $url) {
      $rows[] = [$url->hash, $url->url, $url->host, $url->provider, $created, $url->fingerprintOf(), (int) $url->link, (int) $url->media, $url->revisions];
      foreach ($url->origins as $origin) {
        $origins[] = self::originRow($url, $origin);
      }
      if (\count($rows) >= self::CHUNK) {
        $added += $this->insertUrls($rows);
        $rows = [];
      }
      if (\count($origins) >= self::CHUNK) {
        $this->insert(self::ORIGIN_TABLE, self::ORIGIN_COLUMNS, $origins);
        $origins = [];
      }
    }
    $this->insert(self::ORIGIN_TABLE, self::ORIGIN_COLUMNS, $origins);

    return $added + $this->insertUrls($rows);
  }

  /**
   * Inserts URL rows, in the order of COLUMNS, and a fetch state of each use of each URL due now.
   *
   * @phpstan-param list<list<int|string>> $rows
   * @phpstan-return int<0, max>
   */
  private function insertUrls(array $rows): int {
    foreach (FetchKind::cases() as $kind) {
      $index = \array_search($kind->column(), self::COLUMNS, TRUE);
      $hosts = [];
      foreach ($index === FALSE ? [] : $rows as $row) {
        if (($row[$index] ?? 0) === 1) {
          $hosts[(string) $row[0]] = (string) $row[2];
        }
      }
      $this->fetches->track($kind, $hosts);
    }

    return $this->insert(self::TABLE, self::COLUMNS, $rows);
  }

  /**
   * Replaces the origins and uses of URLs, and the fingerprint of each URL.
   *
   * @phpstan-param array<string, \Drupal\reachability\Url\TrackedUrl> $urls
   * @phpstan-return int<0, max>
   */
  public function replace(array $urls): int {
    foreach (\array_chunk($urls, self::CHUNK, TRUE) as $chunk) {
      $hashes = \array_map(\strval(...), \array_keys($chunk));
      $this->database->delete(self::ORIGIN_TABLE)->condition('url_hash', $hashes, 'IN')->execute();

      // One update of the chunk: CASE gives each URL the URL's own values.
      $cases = ['origins_hash' => 'CASE [url_hash]', 'link' => 'CASE [url_hash]', 'media' => 'CASE [url_hash]', 'revisions' => 'CASE [url_hash]'];
      $arguments = ['origins_hash' => [], 'link' => [], 'media' => [], 'revisions' => []];
      $rows = [];
      foreach ($hashes as $index => $hash) {
        $url = $chunk[$hash];
        $values = ['origins_hash' => $url->fingerprintOf(), 'link' => (int) $url->link, 'media' => (int) $url->media, 'revisions' => $url->revisions];
        foreach ($values as $column => $value) {
          $cases[$column] .= \sprintf(' WHEN :%s_hash%d THEN :%s_value%d', $column, $index, $column, $index);
          $arguments[$column][':' . $column . '_hash' . $index] = $hash;
          $arguments[$column][':' . $column . '_value' . $index] = $value;
        }
        foreach ($url->origins as $origin) {
          $rows[] = self::originRow($url, $origin);
        }
      }
      $update = $this->database->update(self::TABLE);
      foreach ($cases as $column => $case) {
        $update->expression($column, $case . ' END', $arguments[$column]);
      }
      $update->condition('url_hash', $hashes, 'IN')->execute();
      foreach (\array_chunk($rows, self::CHUNK) as $insert) {
        $this->insert(self::ORIGIN_TABLE, self::ORIGIN_COLUMNS, $insert);
      }
    }

    return \count($urls);
  }

  /**
   * Removes URLs by hash, with the origins, fetches and fetch states of each URL.
   *
   * @phpstan-param list<string> $hashes
   * @phpstan-return int<0, max>
   */
  public function remove(array $hashes): int {
    $removed = 0;
    foreach (\array_chunk($hashes, self::CHUNK) as $chunk) {
      $this->database->delete(self::ORIGIN_TABLE)->condition('url_hash', $chunk, 'IN')->execute();
      $this->database->delete(Fetches::TABLE)->condition('url_hash', $chunk, 'IN')->execute();
      $this->database->delete(Fetches::STATE_TABLE)->condition('url_hash', $chunk, 'IN')->execute();
      $removed += \max(0, (int) $this->database->delete(self::TABLE)->condition('url_hash', $chunk, 'IN')->execute());
    }

    return $removed;
  }

  /**
   * Empties the table of the URLs seen by a sync.
   */
  public function clearSeen(): void {
    $this->database->delete(self::SEEN_TABLE)->execute();
  }

  /**
   * Gets which of some URLs a sync has seen already.
   *
   * @phpstan-param list<string> $hashes
   *
   * @return array<string, true>
   *   The hashes of the URLs seen, as keys.
   */
  public function seen(array $hashes): array {
    $seen = [];
    foreach (\array_chunk($hashes, self::CHUNK) as $chunk) {
      foreach ($this->database->select(self::SEEN_TABLE, 's')->fields('s', ['url_hash'])->condition('url_hash', $chunk, 'IN')->execute()?->fetchCol() ?? [] as $hash) {
        $seen[(string) $hash] = TRUE;
      }
    }

    return $seen;
  }

  /**
   * Records URLs a sync has seen, each with the fingerprint the URL had before the sync.
   *
   * @param array<string, string|null> $before
   *   The fingerprint of each URL before the sync, or NULL for a URL the sync added, keyed by hash.
   */
  public function markSeen(array $before): void {
    foreach (\array_chunk($before, self::CHUNK, TRUE) as $chunk) {
      $query = $this->database->insert(self::SEEN_TABLE)->fields(['url_hash', 'origins_hash']);
      foreach ($chunk as $hash => $fingerprint) {
        $query->values([(string) $hash, $fingerprint]);
      }
      $query->execute();
    }
  }

  /**
   * Removes the URLs a sync has not seen, with the origins, fetches and fetch states of each URL.
   *
   * @phpstan-return int<0, max>
   */
  public function removeUnseen(): int {
    $removed = 0;
    do {
      $query = $this->database->select(self::TABLE, 'u')->fields('u', ['url_hash']);
      $query->leftJoin(self::SEEN_TABLE, 's', '[s].[url_hash] = [u].[url_hash]');
      $hashes = \array_values(\array_map(\strval(...), $query->isNull('s.url_hash')->range(0, self::CHUNK)->execute()?->fetchCol() ?? []));
      $removed += $this->remove($hashes);
    } while (\count($hashes) === self::CHUNK);

    return $removed;
  }

  /**
   * Counts the URLs a sync has seen: all, added, and with other origins or uses than before the sync.
   *
   * @return array{int<0, max>, int<0, max>, int<0, max>}
   *   The number of URLs seen, added, and changed.
   */
  public function seenCounts(): array {
    $count = static fn(mixed $value): int => \is_numeric($value) ? \max(0, (int) $value) : 0;
    $seen = $this->database->select(self::SEEN_TABLE, 's')->countQuery()->execute()?->fetchField();
    $added = $this->database->select(self::SEEN_TABLE, 's')->isNull('origins_hash')->countQuery()->execute()?->fetchField();
    $query = $this->database->select(self::SEEN_TABLE, 's');
    $query->innerJoin(self::TABLE, 'u', '[u].[url_hash] = [s].[url_hash]');
    $changed = $query->where('[u].[origins_hash] <> [s].[origins_hash]')->countQuery()->execute()?->fetchField();

    return [$count($seen), $count($added), $count($changed)];
  }

  /**
   * Counts the tracked URLs.
   *
   * @phpstan-return int<0, max>
   */
  public function count(): int {
    $count = $this->database->select(self::TABLE, 'u')->countQuery()->execute()?->fetchField();

    return \is_numeric($count) ? \max(0, (int) $count) : 0;
  }

  /**
   * Reads the URLs of a host, in URL order.
   *
   * @param string $host
   *   The host, lower case, such as `example.com` or `www.example.com`.
   *
   * @return \Generator<\Drupal\reachability\Url\TrackedUrl>
   *   The URLs of the host, without origins (TrackedUrl::fromRow()).
   */
  public function byHost(string $host): \Generator {
    $rows = $this->database->select(self::TABLE, 'u')
      ->fields('u', ['url', 'url_hash', 'host', 'provider'])
      ->condition('host', $host)
      ->orderBy('url')
      ->execute();
    foreach ($rows ?? [] as $row) {
      yield TrackedUrl::fromRow((array) $row);
    }
  }

  /**
   * Reads the URLs of an origin, in URL order.
   *
   * @param string $origin
   *   The graph node id of the origin, such as the node id of an entity.
   *
   * @return \Generator<\Drupal\reachability\Url\TrackedUrl>
   *   The URLs of the origin, without origins (TrackedUrl::fromRow()).
   */
  public function byOrigin(string $origin): \Generator {
    $query = $this->database->select(self::TABLE, 'u')->fields('u', ['url', 'url_hash', 'host', 'provider']);
    $query->innerJoin(self::ORIGIN_TABLE, 'o', '[o].[url_hash] = [u].[url_hash]');
    $rows = $query->condition('o.origin', $origin)->orderBy('u.url')->execute();
    foreach ($rows ?? [] as $row) {
      yield TrackedUrl::fromRow((array) $row);
    }
  }

  /**
   * Reads the URLs of some origins.
   *
   * @phpstan-param list<string> $origins
   *
   * @return array<string, string>
   *   The URLs that have one of the origins, keyed by the hash of each URL.
   */
  public function ofOrigins(array $origins): array {
    $urls = [];
    foreach (\array_chunk($origins, self::CHUNK) as $chunk) {
      $query = $this->database->select(self::TABLE, 'u')->fields('u', ['url_hash', 'url']);
      $query->innerJoin(self::ORIGIN_TABLE, 'o', '[o].[url_hash] = [u].[url_hash]');
      foreach ($query->condition('o.origin', $chunk, 'IN')->execute()?->fetchAllKeyed() ?? [] as $hash => $url) {
        $urls[(string) $hash] = (string) $url;
      }
    }

    return $urls;
  }

  /**
   * Inserts rows in one query, each row a value per column in the order of $fields.
   *
   * @phpstan-param list<string> $fields
   * @phpstan-param list<list<int|string>> $rows
   * @phpstan-return int<0, max>
   */
  private function insert(string $table, array $fields, array $rows): int {
    if ($rows === []) {
      return 0;
    }
    $query = $this->database->insert($table)->fields($fields);
    foreach ($rows as $row) {
      $query->values($row);
    }
    $query->execute();

    return \count($rows);
  }

  /**
   * Builds an origin row.
   *
   * @return list<int|string>
   *   The row, in the order of ORIGIN_COLUMNS.
   */
  private static function originRow(TrackedUrl $url, string $origin): array {
    $use = $url->originUse($origin);

    return [$url->hash, $origin, (int) (($use & TrackedUrl::LINK) !== 0), (int) (($use & TrackedUrl::MEDIA) !== 0), $url->originRevisions[$origin] ?? $url->revisions];
  }

}
