<?php

declare(strict_types=1);

namespace Drupal\reachability\Export\Xlsx;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Export;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The XLSX export format, written with phpoffice/phpspreadsheet.
 *
 * The sheet has the header, then a row for each table row. The sheet also:
 * - links each value that has a page on the site (ExportLink).
 * - gives each value of a categorical column, such as a media type, a colour.
 * - fills the cell of each value that has a fill colour (ExportFill), such as the status of a fetch.
 * - keeps the header in view while the sheet scrolls.
 * - adds filters and sorting to the header.
 *
 * Every value is text or a number, never a formula. So an entity label or a URL that starts with `=` cannot run in
 * the spreadsheet that opens the export.
 *
 * The sheet is built in memory, then written. CSV is written one row at a time instead.
 *
 * @internal
 */
final class XlsxFormat implements Export\ExportFormatInterface {

  /**
   * The fill colours (RGB) of the values in a categorical column.
   *
   * The colours are used in order of the first row of each value. Each colour is light enough for the text, and
   * differs from the next colour.
   */
  public const CATEGORY_FILLS = [
    'DBEAFE',
    'DCFCE7',
    'FEF3C7',
    'FCE7F3',
    'EDE9FE',
    'CFFAFE',
    'FFEDD5',
    'E0E7FF',
    'ECFCCB',
    'FEE2E2',
  ];

  /**
   * The text colour (RGB) of a hyperlink.
   */
  public const LINK_COLOUR = '0563C1';

  /**
   * The fill colour (RGB) of the header.
   */
  public const HEADER_FILL = 'E5E7EB';

  public function id(): string {
    return 'xlsx';
  }

  public function label(): TranslatableMarkup {
    return new TranslatableMarkup('XLSX');
  }

  public function mimeType(): string {
    return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
  }

  public function extension(): string {
    return 'xlsx';
  }

  public function write(Export\ExportTable $table, $stream): void {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $keys = \array_keys($table->columns);
    $columns = \count($keys);

    foreach ($table->header() as $i => $label) {
      $sheet->getCell([$i + 1, 1])->setValueExplicit($label, DataType::TYPE_STRING);
    }
    $header = $sheet->getStyle([1, 1, $columns, 1]);
    $header->getFont()->setBold(TRUE);
    $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::HEADER_FILL);

    // The fill colour of each value in each categorical column, keyed by column, then by value.
    $categories = \array_fill_keys($table->categorical, []);
    $row = 1;
    foreach ($table->cells() as $cells) {
      $row++;
      foreach ($cells as $i => $value) {
        if ($value === NULL) {
          continue;
        }
        $cell = $sheet->getCell([$i + 1, $row]);
        $style = $sheet->getStyle([$i + 1, $row]);
        $link = NULL;
        $fill = NULL;
        if ($value instanceof Export\ExportLink) {
          $link = $value;
          $value = $link->text;
        }
        elseif ($value instanceof Export\ExportFill) {
          $fill = $value->rgb;
          $value = $value->value;
        }
        $cell->setValueExplicit($value, \is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        // Setting the cell value removes the hyperlink, so the hyperlink is set after the value.
        if ($link !== NULL) {
          $cell->getHyperlink()->setUrl($link->href());
          $style->getFont()->setUnderline(Font::UNDERLINE_SINGLE)->getColor()->setRGB(self::LINK_COLOUR);
        }
        if (\is_string($value) && \str_contains($value, "\n")) {
          $style->getAlignment()->setWrapText(TRUE);
        }
        $key = $keys[$i];
        if ($fill === NULL && isset($categories[$key])) {
          $fill = $categories[$key][$value] ??= self::CATEGORY_FILLS[\count($categories[$key]) % \count(self::CATEGORY_FILLS)];
        }
        if ($fill !== NULL) {
          $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
        }
      }
    }

    $sheet->freezePane('A2');
    $sheet->setAutoFilter([1, 1, $columns, $row]);
    for ($i = 1; $i <= $columns; $i++) {
      $sheet->getColumnDimensionByColumn($i)->setAutoSize(TRUE);
    }

    (new Xlsx($spreadsheet))->save($stream);
    $spreadsheet->disconnectWorksheets();
  }

}
