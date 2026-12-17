<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

use Drupal\Core\Database\Connection;

/**
 * Reads and writes the state of each host: when the host is free, and when its URL due first, last started.
 *
 * @internal
 */
final readonly class FetchHosts {

  /**
   * The table of the state of each host.
   */
  public const TABLE = 'reachability_fetch_host';

  public function __construct(
    private Connection $database,
  ) {
  }

  /**
   * Marks hosts due now, adding the hosts the table does not have.
   *
   * @phpstan-param list<string> $hosts
   */
  public function markDue(array $hosts): void {
    if ($hosts === []) {
      return;
    }
    $known = $this->database->select(self::TABLE, 'h')
      ->fields('h', ['host'])
      ->condition('host', $hosts, 'IN')
      ->execute()
      ?->fetchCol() ?? [];
    if ($known !== []) {
      $this->database->update(self::TABLE)->fields(['first_started' => 0])->condition('host', $known, 'IN')->execute();
    }
    $new = \array_diff($hosts, $known);
    if ($new === []) {
      return;
    }
    $query = $this->database->insert(self::TABLE)->fields(['host', 'free', 'first_started']);
    foreach ($new as $host) {
      $query->values([$host, 0, 0]);
    }
    $query->execute();
  }

  /**
   * Gets at most $limit free hosts with a URL due, the host due first first.
   *
   * $interval is the fetch interval, in seconds.
   *
   * @phpstan-param positive-int $interval
   * @phpstan-param positive-int $limit
   * @phpstan-return list<string>
   */
  public function due(\DateTimeInterface $now, int $interval, int $limit): array {
    $hosts = $this->database->select(self::TABLE, 'h')
      ->fields('h', ['host'])
      ->condition('first_started', $now->getTimestamp() - $interval, '<=')
      ->condition('free', $now->getTimestamp(), '<=')
      ->orderBy('first_started')
      ->orderBy('host')
      ->range(0, $limit)
      ->execute()
      ?->fetchCol() ?? [];

    return \array_values(\array_map(\strval(...), $hosts));
  }

  /**
   * Sets when a host is free: when the next fetch from the host may start.
   */
  public function freeAt(string $host, \DateTimeInterface $free): void {
    $this->database->update(self::TABLE)->fields(['free' => $free->getTimestamp()])->condition('host', $host)->execute();
  }

  /**
   * Gets when a host is free.
   *
   * @return \DateTimeImmutable|null
   *   The time, or NULL when the table does not have the host.
   */
  public function free(string $host): ?\DateTimeImmutable {
    $free = $this->database->select(self::TABLE, 'h')->fields('h', ['free'])->condition('host', $host)->execute()?->fetchField();

    return \is_numeric($free) ? \DateTimeImmutable::createFromTimestamp((int) $free) : NULL;
  }

  /**
   * Sets when the URL of a host due first last started, or removes a free host without URLs.
   *
   * A host without URLs that is not free yet is kept until the next dispatch after the host is free, so a URL added
   * again waits for the host.
   */
  public function setFirstStarted(string $host, ?\DateTimeInterface $started, \DateTimeInterface $now): void {
    if ($started === NULL) {
      $this->database->delete(self::TABLE)->condition('host', $host)->condition('free', $now->getTimestamp(), '<=')->execute();
      return;
    }
    $this->database->update(self::TABLE)->fields(['first_started' => $started->getTimestamp()])->condition('host', $host)->execute();
  }

}
