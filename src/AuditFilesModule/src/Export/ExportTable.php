<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export;

use Drupal\auditfiles\Report as Reports;

/**
 * The table that a report exports.
 *
 * The table has the columns, then a row for each entry, in report order (FileReportInterface::export()). Any format
 * (ExportFormatInterface) can write the table.
 *
 * Each row is built from an entry while the format writes the row. So an export of every entry uses no more memory
 * than the entries.
 *
 * A value can link to a page of the site (ExportLink). A column can be categorical, with a few values that group the
 * rows, such as a media type. A format such as XLSX links the values and colours each category. A format such as CSV
 * writes the values only.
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
   * @param \Closure(T): array<string, ExportLink|string|int|null> $row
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
   * Reads the entries from the graph before a format writes the rows.
   *
   * A collection of entries (EntryCollection) keeps the entries once read, so the rows are built from the same entries.
   * Reading first means that a graph that cannot be read fails before the download starts.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  public function read(): void {
    if ($this->entries instanceof Reports\EntryCollection) {
      $this->entries->entries();
    }
  }

  /**
   * Gets the column labels in order, which are the table header.
   *
   * @return list<string>
   *   The labels.
   */
  public function header(): array {
    return \array_map(static fn(\Stringable|string $label): string => (string) $label, $this->columns) |> \array_values(...);
  }

  /**
   * Builds the row of each entry, with each linked value as the link text.
   *
   * @return \Generator<int, list<string|int|null>>
   *   The rows, with the values in column order. A column without a value is NULL.
   */
  public function rows(): \Generator {
    foreach ($this->cells() as $cells) {
      yield \array_map(static fn(ExportLink|string|int|null $value): string|int|null => $value instanceof ExportLink ? $value->text : $value, $cells);
    }
  }

  /**
   * Builds the row of each entry, with the links.
   *
   * A value that links to a page of the site is an ExportLink.
   *
   * @return \Generator<int, list<ExportLink|string|int|null>>
   *   The rows, with the values in column order. A column without a value is NULL.
   */
  public function cells(): \Generator {
    $keys = \array_keys($this->columns);
    foreach ($this->entries as $entry) {
      $row = ($this->row)($entry);
      yield \array_map(static fn(string $key): ExportLink|string|int|null => $row[$key] ?? NULL, $keys);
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
   * @param list<string> $values
   *   The values.
   */
  public static function lines(array $values): string {
    return \implode("\n", $values);
  }

  /**
   * Formats the referrers of a file as a row value.
   *
   * A single referrer links to the referrer page, or else to the graph page of the referrer, as on the report page.
   * Several referrers are the labels, one per line, without links.
   *
   * @param list<Reports\Referrer> $referrers
   *   The referrers that use the file.
   */
  public static function referrers(array $referrers): ExportLink|string {
    $url = \count($referrers) === 1 ? $referrers[0]->url ?? $referrers[0]->graph : NULL;
    if ($url !== NULL) {
      return new ExportLink(
        text: $referrers[0]->label,
        url: $url,
      );
    }

    return self::lines(\array_map(static fn(Reports\Referrer $referrer): string => $referrer->label, $referrers));
  }

}
