<?php

declare(strict_types=1);

namespace Drupal\reachability\Export\Csv;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Export;
use League\Csv\EscapeFormula;
use League\Csv\Writer;

/**
 * The CSV export format, written with league/csv.
 *
 * A value that a spreadsheet reads as a formula, such as a label that starts with `=`, is escaped (EscapeFormula). So
 * an entity label or a URL cannot run in the spreadsheet that opens the export.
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
