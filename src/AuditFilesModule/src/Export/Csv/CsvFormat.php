<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export\Csv;

use Drupal\auditfiles\Export;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use League\Csv\EscapeFormula;
use League\Csv\Writer;

/**
 * The CSV export format, written with league/csv.
 *
 * The file has the header, then a record for each row.
 *
 * A value that a spreadsheet reads as a formula, such as a label that starts with `=`, is escaped (EscapeFormula). So
 * a file label or media label cannot run in the spreadsheet that opens the export.
 *
 * @internal
 */
final class CsvFormat implements Export\ExportFormatInterface {

  public function id(): string {
    return 'csv';
  }

  public function label(): TranslatableMarkup {
    return new TranslatableMarkup('CSV');
  }

  public function mimeType(): string {
    return 'text/csv; charset=utf-8';
  }

  public function extension(): string {
    return 'csv';
  }

  public function write(Export\ExportTable $table, $stream): void {
    $writer = Writer::from($stream);
    $writer->addFormatter((new EscapeFormula())->escapeRecord(...));
    $writer->insertOne($table->header());
    foreach ($table->rows() as $row) {
      $writer->insertOne($row);
    }
  }

}
