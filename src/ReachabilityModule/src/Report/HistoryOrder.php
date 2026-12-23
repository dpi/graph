<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A column the fetches of the History page of a URL sort by.
 *
 * The value is the `order` of the URL query, and the direction is the `sort`, `asc` or `desc`.
 *
 * @internal
 */
enum HistoryOrder: string {

  case Fetched = 'fetched';
  case Status = 'status';

  /**
   * The URL query key of the column.
   */
  public const ORDER = 'order';

  /**
   * The URL query key of the direction.
   */
  public const SORT = 'sort';

  /**
   * Reads the column and direction from the URL query of a page.
   *
   * The default is the latest fetch first. A column without a direction sorts in the first direction of the column.
   *
   * @phpstan-param array<mixed> $query
   *
   * @return array{\Drupal\reachability\Report\HistoryOrder, \SortDirection}
   *   The column, and the direction.
   */
  public static function fromQuery(array $query): array {
    $order = \is_string($query[self::ORDER] ?? NULL) ? self::tryFrom($query[self::ORDER]) : NULL;
    $order ??= self::Fetched;
    $direction = match ($query[self::SORT] ?? NULL) {
      'asc' => \SortDirection::Ascending,
      'desc' => \SortDirection::Descending,
      default => $order->firstDirection(),
    };

    return [$order, $direction];
  }

  /**
   * Builds the URL query of the column and a direction.
   *
   * @phpstan-return array{order: string, sort: 'asc'|'desc'}
   */
  public function query(\SortDirection $direction): array {
    return [
      self::ORDER => $this->value,
      self::SORT => $direction === \SortDirection::Ascending ? 'asc' : 'desc',
    ];
  }

  /**
   * Gets the direction a click on the header sorts in first: the latest fetch first, and the lowest status first.
   */
  public function firstDirection(): \SortDirection {
    return match ($this) {
      self::Fetched => \SortDirection::Descending,
      self::Status => \SortDirection::Ascending,
    };
  }

  /**
   * Gets the header of the column.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Fetched => new TranslatableMarkup('Fetched'),
      self::Status => new TranslatableMarkup('Status'),
    };
  }

  /**
   * Sorts fetches by the column, in a direction.
   *
   * Fetches with the same status are the latest first.
   *
   * @phpstan-param list<array{fetched: \DateTimeImmutable, status: int, error: string|null, redirects: \Drupal\reachability\Fetch\FetchRedirects}> $fetches
   * @phpstan-return list<array{fetched: \DateTimeImmutable, status: int, error: string|null, redirects: \Drupal\reachability\Fetch\FetchRedirects}>
   */
  public function sort(array $fetches, \SortDirection $direction): array {
    $sign = $direction === \SortDirection::Ascending ? 1 : -1;
    \usort($fetches, fn(array $a, array $b): int => match ($this) {
      self::Fetched => $sign * ($a['fetched'] <=> $b['fetched']),
      self::Status => $sign * ($a['status'] <=> $b['status']) ?: $b['fetched'] <=> $a['fetched'],
    });

    return $fetches;
  }

}
