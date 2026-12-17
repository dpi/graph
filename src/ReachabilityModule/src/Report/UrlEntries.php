<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

/**
 * A page of the URLs of a report, and the number of URLs that match the filter, on every page.
 *
 * @implements \IteratorAggregate<int, \Drupal\reachability\Report\UrlEntry>
 *
 * @internal
 */
final readonly class UrlEntries implements \IteratorAggregate, \Countable {

  /**
   * @param int<0, max> $total
   *   The number of URLs that match the filter, on every page.
   * @param list<\Drupal\reachability\Report\UrlEntry> $entries
   *   The URLs of the page, in URL order.
   */
  public function __construct(
    public int $total,
    public array $entries,
  ) {
  }

  /**
   * @phpstan-return \Iterator<int, \Drupal\reachability\Report\UrlEntry>
   */
  public function getIterator(): \Iterator {
    return new \ArrayIterator($this->entries);
  }

  public function count(): int {
    return \count($this->entries);
  }

}
