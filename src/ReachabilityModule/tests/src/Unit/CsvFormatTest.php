<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\Core\Url;
use Drupal\reachability\Export;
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
#[Attributes\CoversClass(Export\ExportLink::class)]
#[Attributes\CoversClass(Export\ExportFill::class)]
#[Attributes\CoversClass(Export\ReportExporter::class)]
#[Attributes\Group('reachability')]
final class CsvFormatTest extends TestCase {

  /**
   * Tests that the row values are in column order, whatever the order in the row.
   *
   * A missing or NULL value is empty.
   */
  public function testRows(): void {
    $table = new Export\ExportTable(
      columns: ['url' => 'URL', 'status' => 'Status', 'used-by' => 'Used by'],
      entries: [(object) ['url' => 'https://example.com/a', 'status' => 200], (object) ['url' => 'https://example.com/b,c', 'status' => NULL]],
      row: static fn(object $url): array => ['status' => $url->status, 'url' => $url->url],
    );
    self::assertSame(['URL', 'Status', 'Used by'], $table->header());
    self::assertSame([['https://example.com/a', 200, NULL], ['https://example.com/b,c', NULL, NULL]], [...$table->rows()]);

    self::assertSame("URL,Status,\"Used by\"\nhttps://example.com/a,200,\n\"https://example.com/b,c\",,\n", self::csv($table));
  }

  /**
   * Tests that a linked value is the link text, and a filled value is the value.
   */
  public function testLinksAndFills(): void {
    $table = new Export\ExportTable(
      columns: ['url' => 'URL', 'status' => 'Status'],
      entries: [(object) ['url' => 'https://example.com/a', 'status' => 404]],
      row: static fn(object $url): array => [
        'url' => new Export\ExportLink(text: $url->url, url: Url::fromUri($url->url)),
        'status' => new Export\ExportFill(value: $url->status, rgb: 'FFC7CE'),
      ],
    );

    self::assertSame("URL,Status\nhttps://example.com/a,404\n", self::csv($table));
  }

  /**
   * Tests that several values in one value are enclosed, one per line, and that formulas are escaped.
   *
   * A value that a spreadsheet reads as a formula is escaped, so the formula does not run in the spreadsheet that
   * opens the export.
   */
  public function testFormulas(): void {
    $table = new Export\ExportTable(
      columns: ['label' => 'URL', 'used-by' => 'Used by'],
      entries: [(object) ['label' => '=HYPERLINK("http://example.com")', 'usedBy' => ['Home', 'About']]],
      row: static fn(object $url): array => ['label' => $url->label, 'used-by' => Export\ExportTable::lines($url->usedBy)],
    );

    self::assertSame("URL,\"Used by\"\n\"'=HYPERLINK(\"\"http://example.com\"\")\",\"Home\nAbout\"\n", self::csv($table));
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
   * @phpstan-param Export\ExportTable<object> $table
   */
  private static function csv(Export\ExportTable $table): string {
    $stream = fopen('php://memory', 'w+b');
    (new Export\Csv\CsvFormat())->write($table, $stream);
    rewind($stream);

    return stream_get_contents($stream);
  }

}
