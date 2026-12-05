<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;

/**
 * Selects the entries of a report (FileReportInterface::entries()).
 *
 * The query has a filter and a page. The filter is the search and the conditions, and an entry must match both. The
 * report total (EntryCollection::total()) counts the entries that match the filter. The page selects which of the
 * matching entries are in the collection, in report order.
 *
 * @internal
 */
final readonly class ReportQuery {

  /**
   * @param string|null $search
   *   The text to search for, or NULL for every entry. The entry `uri` must contain the text, ignoring case. For an
   *   entry without a `uri` (Dangling usage), the text is the file id. For a media item (Media files), the media
   *   `label` must contain the text, ignoring case.
   * @param int|null $limit
   *   The most entries on the page, at least 1. NULL for every entry after the offset.
   * @param int $offset
   *   The number of entries before the page, in report order, at least 0.
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions that the props of the listed node must all match (PropsFilter). The listed node is the file, the
   *   file entity or the media item. An empty list for every entry.
   *
   * @throws \InvalidArgumentException
   *   When the limit is less than 1, or the offset less than 0.
   */
  public function __construct(
    public ?string $search = NULL,
    public ?int $limit = NULL,
    public int $offset = 0,
    public array $conditions = [],
  ) {
    if ($limit !== NULL && $limit < 1) {
      throw new \InvalidArgumentException(\sprintf('A report query\'s limit is at least 1, not %d', $limit));
    }
    if ($offset < 0) {
      throw new \InvalidArgumentException(\sprintf('A report query\'s offset is at least 0, not %d', $offset));
    }
  }

  /**
   * Creates the query of a page of entries.
   *
   * The pages are numbered as a pager numbers pages, so the first page is 0.
   *
   * @param int<0, max> $page
   *   The page number.
   * @param positive-int $limit
   *   The number of entries on a page.
   * @param string|null $search
   *   The search, the same as for the constructor.
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions, the same as for the constructor.
   */
  public static function page(int $page, int $limit, ?string $search = NULL, array $conditions = []): self {
    return new self(
      search: $search,
      limit: $limit,
      offset: $page * $limit,
      conditions: $conditions,
    );
  }

  /**
   * Checks whether the props of an entry node match every condition.
   *
   * A report that filters the entries in PHP, rather than in the store query, uses this check.
   */
  public function matches(Props\PropsInterface $props): bool {
    return \array_all($this->conditions, static fn (Filter\Condition $condition): bool => $condition->matches($props->get($condition->prop)));
  }

  /**
   * Counts the entries on the page, from a total.
   *
   * The page has the entries after the offset, up to the limit.
   *
   * @param int<0, max> $total
   *   The number of entries that match the filter.
   *
   * @return int<0, max>
   *   The count.
   */
  public function size(int $total): int {
    $size = $total - $this->offset;

    return \max(0, $this->limit === NULL ? $size : \min($size, $this->limit));
  }

  /**
   * Gets the page of the entries.
   *
   * @param array<array-key, T> $entries
   *   The entries that match the filter, in report order.
   *
   * @return list<T>
   *   The entries of the page.
   *
   * @template T
   */
  public function slice(array $entries): array {
    return \array_slice($entries, $this->offset, $this->limit) |> \array_values(...);
  }

}
