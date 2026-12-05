<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

/**
 * A page of report entries.
 *
 * The report query (ReportQuery) selects the entries. The collection has a page of the entries in report order, and
 * the total number of entries that match the query filter.
 *
 * The graph is read on first use, and only as much as needed. total() and count() count the matching entries without
 * building the entries, so without the order or the referrers. The counters of the File audit page need only the
 * counts. Iterating builds the entries of the page, and the total at the same time.
 *
 * Each report has a collection class for the entry class of the report, so all entries in a collection are of one
 * class.
 *
 * @template-covariant T of object
 * @implements \IteratorAggregate<int, T>
 *
 * @internal
 */
abstract class EntryCollection implements \IteratorAggregate, \Countable {

  /**
   * The number of entries that match the query filter, once counted or built.
   *
   * @var int<0, max>|null
   */
  private ?int $total = NULL;

  /**
   * The page of entries, once built.
   *
   * @var list<T>|null
   */
  private ?array $entries = NULL;

  /**
   * @param ReportQuery $query
   *   The query.
   * @param \Closure(): int<0, max> $count
   *   Counts the entries that match the query filter, without building the entries.
   * @param \Closure(): array{int<0, max>, list<T>} $build
   *   Builds the entries that match the query filter. Returns the total, then the page of entries.
   */
  final public function __construct(
    private readonly ReportQuery $query,
    private readonly \Closure $count,
    private readonly \Closure $build,
  ) {
  }

  /**
   * Counts the entries that match the query filter, on every page.
   *
   * @return int<0, max>
   *   The total.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  final public function total(): int {
    return $this->total ??= ($this->count)();
  }

  /**
   * Counts the entries on the page.
   *
   * The count comes from the total, so the entries are not built.
   *
   * @return int<0, max>
   *   The count.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  final public function count(): int {
    return $this->entries !== NULL ? \count($this->entries) : $this->query->size($this->total());
  }

  /**
   * Gets the page of entries, in report order.
   *
   * @return list<T>
   *   The entries.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  final public function entries(): array {
    if ($this->entries === NULL) {
      [$this->total, $this->entries] = ($this->build)();
    }

    return $this->entries;
  }

  /**
   * @return \Iterator<int, T>
   *   The page of entries.
   */
  final public function getIterator(): \Iterator {
    return new \ArrayIterator($this->entries());
  }

}
