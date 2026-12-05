<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Traits;

use Drupal\auditfiles\Export;

/**
 * Reads a report export (FileReportInterface::export()) as data.
 */
trait ExportTableTrait {

  /**
   * Reads the header, then the rows, of an export.
   *
   * @param Export\ExportTable<object> $table
   *   The export.
   * @param list<int>|null $columns
   *   The columns; NULL for every column.
   *
   * @return list<list<string|int|null>>
   *   The header, then each row, with only the columns asked for.
   */
  protected static function exported(Export\ExportTable $table, ?array $columns = NULL): array {
    $rows = [];
    foreach ([$table->header(), ...$table->rows()] as $row) {
      $rows[] = $columns === NULL ? $row : \array_map(static fn(int $column): string|int|null => $row[$column], $columns);
    }

    return $rows;
  }

}
