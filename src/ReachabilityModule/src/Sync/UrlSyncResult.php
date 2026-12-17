<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

/**
 * What a sync of the URLs changed (UrlSync).
 *
 * @internal
 */
final readonly class UrlSyncResult {

  /**
   * @param string $graph
   *   The id of the graph the URLs were read from.
   * @param int<0, max> $added
   *   The number of URLs found in the graph and added to the URL table, with the origins of each.
   * @param int<0, max> $removed
   *   The number of URLs no longer found in the graph and removed from the URL table, with the origins of each.
   * @param int<0, max> $changed
   *   The number of URLs the URL table already had, whose origins changed and were replaced.
   * @param int<0, max> $unchanged
   *   The number of URLs the URL table already had, with the same origins.
   */
  public function __construct(
    public string $graph,
    public int $added,
    public int $removed,
    public int $changed,
    public int $unchanged,
  ) {
  }

  /**
   * Gets the number of URLs the URL table has after the sync.
   *
   * @phpstan-return int<0, max>
   */
  public function total(): int {
    return $this->added + $this->changed + $this->unchanged;
  }

}
