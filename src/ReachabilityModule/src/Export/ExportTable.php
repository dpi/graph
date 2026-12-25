<?php

declare(strict_types=1);

namespace Drupal\reachability\Export;

use Drupal\reachability\Report as Reports;

/**
 * The table that a report exports.
 *
 * @template-covariant T of object
 *
 * @internal
 */
final readonly class ExportTable {

  /**
   * @param array<string, \Stringable|string> $columns
   *   The column labels in order, keyed by column key.
   * @param iterable<T> $entries
   *   The entries, in report order.
   * @param \Closure(T): array<string, ExportLink|ExportFill|string|int|null> $row
   *   Builds the values of an entry, keyed by column. A column without a value is missing or NULL.
   * @param list<string> $categorical
   *   The keys of the categorical columns. A categorical column has a few values that group the rows, such as a media
   *   type.
   */
  public function __construct(
    public array $columns,
    private iterable $entries,
    private \Closure $row,
    public array $categorical = [],
  ) {
  }

  /**
   * Gets the column labels in order, which are the table header.
   *
   * @phpstan-return list<string>
   */
  public function header(): array {
    return \array_map(static fn(\Stringable|string $label): string => (string) $label, $this->columns) |> \array_values(...);
  }

  /**
   * Builds the row of each entry, with each linked value as the link text, and each filled value as the value.
   *
   * @return \Generator<int, list<string|int|null>>
   *   The rows, with the values in column order. A column without a value is NULL.
   */
  public function rows(): \Generator {
    foreach ($this->cells() as $cells) {
      yield \array_map(static fn(ExportLink|ExportFill|string|int|null $value): string|int|null => match (TRUE) {
        $value instanceof ExportLink => $value->text,
        $value instanceof ExportFill => $value->value,
        default => $value,
      }, $cells);
    }
  }

  /**
   * Builds the row of each entry, with the links and the fill colours.
   *
   * A value that links to a page of the site is an ExportLink. A value with a fill colour is an ExportFill.
   *
   * @return \Generator<int, list<ExportLink|ExportFill|string|int|null>>
   *   The rows, with the values in column order. A column without a value is NULL.
   */
  public function cells(): \Generator {
    $keys = \array_keys($this->columns);
    foreach ($this->entries as $entry) {
      $row = ($this->row)($entry);
      yield \array_map(static fn(string $key): ExportLink|ExportFill|string|int|null => $row[$key] ?? NULL, $keys);
    }
  }

  /**
   * Formats a time as a row value, in ISO 8601 and the time zone of the request.
   *
   * @param int|null $timestamp
   *   A Unix timestamp, or NULL for none.
   */
  public static function time(?int $timestamp): ?string {
    return $timestamp === NULL ? NULL : \date(\DATE_ATOM, $timestamp);
  }

  /**
   * Joins several values into one row value, one value per line.
   *
   * @phpstan-param list<string> $values
   */
  public static function lines(array $values): string {
    return \implode("\n", $values);
  }

  /**
   * Formats the origins of a URL as a row value.
   *
   * A single origin links to the origin page, or else to the graph page of the origin, as on the report page. Several
   * origins are the labels, one per line, without links.
   *
   * $more is a last line after the labels, such as the number of uses without a media item. A value with the line has
   * no link.
   *
   * @phpstan-param list<\Drupal\reachability\Report\Origin> $origins
   */
  public static function origins(array $origins, ?string $more = NULL): ExportLink|string {
    if ($more !== NULL) {
      return self::lines([...\array_map(static fn(Reports\Origin $origin): string => $origin->label, $origins), $more]);
    }
    $url = \count($origins) === 1 ? $origins[0]->url ?? $origins[0]->graph : NULL;
    if ($url !== NULL) {
      return new ExportLink(
        text: $origins[0]->label,
        url: $url,
      );
    }

    return self::lines(\array_map(static fn(Reports\Origin $origin): string => $origin->label, $origins));
  }

}
