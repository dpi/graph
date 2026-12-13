<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit;

use Drupal\auditfiles\Export;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use function Safe\fopen;
use function Safe\rewind;
use function Safe\stream_get_contents;

/**
 * Tests the CSV export format.
 *
 * The file has the table header, then a record for each row, in column order.
 */
#[Attributes\CoversClass(Export\Csv\CsvFormat::class)]
#[Attributes\CoversClass(Export\ExportTable::class)]
#[Attributes\CoversClass(Export\ReportExporter::class)]
#[Attributes\Group('auditfiles')]
final class CsvFormatTest extends TestCase {

  /**
   * Tests that the row values are in column order, whatever the order in the row.
   *
   * A missing or NULL value is empty.
   */
  public function testRows(): void {
    $table = new Export\ExportTable(
      columns: ['uri' => 'File', 'size' => 'Size (bytes)', 'used-by' => 'Used by'],
      entries: [(object) ['uri' => 'public://a.txt', 'size' => 3], (object) ['uri' => 'public://b, c.txt', 'size' => NULL]],
      row: static fn(object $file): array => ['size' => $file->size, 'uri' => $file->uri],
    );
    self::assertSame(['File', 'Size (bytes)', 'Used by'], $table->header());
    self::assertSame([['public://a.txt', 3, NULL], ['public://b, c.txt', NULL, NULL]], [...$table->rows()]);

    self::assertSame("File,\"Size (bytes)\",\"Used by\"\npublic://a.txt,3,\n\"public://b, c.txt\",,\n", self::csv($table));
  }

  /**
   * Tests that several values in one value are enclosed, one per line, and that formulas are escaped.
   *
   * A value that a spreadsheet reads as a formula is escaped, so the formula does not run in the spreadsheet that
   * opens the export.
   */
  public function testFormulas(): void {
    $table = new Export\ExportTable(
      columns: ['label' => 'File', 'used-by' => 'Used by'],
      entries: [(object) ['label' => '=HYPERLINK("http://example.com")', 'usedBy' => ['Home', 'About']]],
      row: static fn(object $file): array => ['label' => $file->label, 'used-by' => Export\ExportTable::lines($file->usedBy)],
    );

    self::assertSame("File,\"Used by\"\n\"'=HYPERLINK(\"\"http://example.com\"\")\",\"Home\nAbout\"\n", self::csv($table));
  }

  /**
   * Tests that a time is ISO 8601, in the time zone of the request.
   *
   * A NULL time is an empty value.
   */
  public function testTimes(): void {
    $timezone = \date_default_timezone_get();
    \date_default_timezone_set('Australia/Perth');
    try {
      self::assertSame('2026-10-25T08:00:00+08:00', Export\ExportTable::time(1792886400));
      self::assertNull(Export\ExportTable::time(NULL));
    }
    finally {
      \date_default_timezone_set($timezone);
    }
  }

  /**
   * Tests that the exporter has each format by format id.
   */
  public function testFormatsById(): void {
    $csv = new Export\Csv\CsvFormat();
    $exporter = new Export\ReportExporter([$csv]);
    self::assertSame(['csv' => $csv], $exporter->formats());
    self::assertSame($csv, $exporter->format('csv'));
    self::assertNull($exporter->format('ods'));
  }

  /**
   * Writes a table as CSV.
   *
   * @param Export\ExportTable<object> $table
   *   The table.
   */
  private static function csv(Export\ExportTable $table): string {
    $stream = fopen('php://memory', 'w+b');
    (new Export\Csv\CsvFormat())->write($table, $stream);
    rewind($stream);

    return stream_get_contents($stream);
  }

}
