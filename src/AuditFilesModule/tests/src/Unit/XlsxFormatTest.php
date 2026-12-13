<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\GeneratedUrl;
use Drupal\Core\Url;
use Drupal\Core\Utility\UnroutedUrlAssemblerInterface;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use function Safe\file_put_contents;
use function Safe\fopen;
use function Safe\rewind;
use function Safe\stream_get_contents;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * Tests the XLSX export format.
 *
 * The sheet has the header, then a row for each table row. Each linked value is a hyperlink to the page of the value.
 * Each value of a categorical column has a colour.
 */
#[Attributes\CoversClass(Export\Xlsx\XlsxFormat::class)]
#[Attributes\CoversClass(Export\ExportLink::class)]
#[Attributes\CoversClass(Export\ExportTable::class)]
#[Attributes\Group('auditfiles')]
final class XlsxFormatTest extends TestCase {

  /**
   * Tests the values, in column order.
   *
   * A number is a number, and text is text, even text that starts with `=`. A value of several lines wraps.
   */
  public function testValues(): void {
    $table = new Export\ExportTable(
      columns: ['label' => 'File', 'size' => 'Size (bytes)', 'used-by' => 'Used by'],
      entries: [
        (object) ['label' => 'a.txt', 'size' => 3, 'usedBy' => ['Home', 'About']],
        (object) ['label' => '=HYPERLINK("http://example.com")', 'size' => NULL, 'usedBy' => []],
      ],
      row: static fn(object $file): array => ['size' => $file->size, 'label' => $file->label, 'used-by' => Export\ExportTable::lines($file->usedBy)],
    );
    $sheet = self::sheet($table);

    self::assertSame([
      ['File', 'Size (bytes)', 'Used by'],
      ['a.txt', 3, "Home\nAbout"],
      ['=HYPERLINK("http://example.com")', NULL, NULL],
    ], $sheet->toArray(NULL, FALSE, FALSE, FALSE));
    self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A3')->getDataType());
    self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B2')->getDataType());
    self::assertTrue($sheet->getStyle('C2')->getAlignment()->getWrapText());

    // The header is bold, stays in view, and filters the rows.
    self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());
    self::assertSame('A2', $sheet->getFreezePane());
    self::assertSame('A1:C3', $sheet->getAutoFilter()->getRange());
  }

  /**
   * Tests that a linked value is an absolute hyperlink to the page of the value.
   *
   * A single referrer links to the referrer page, or else to the graph page of the referrer. Several referrers are one
   * per line, without links.
   */
  public function testLinks(): void {
    $table = new Export\ExportTable(
      columns: ['label' => 'File', 'used-by' => 'Used by'],
      entries: [
        (object) ['label' => 'a.txt', 'graph' => self::url('/graph/a'), 'usedBy' => [new Reports\Referrer('Home', self::url('/home'), self::url('/graph/home'))]],
        (object) ['label' => 'b.txt', 'graph' => NULL, 'usedBy' => [new Reports\Referrer('Contact', NULL, self::url('/graph/contact'))]],
        (object) ['label' => 'c.txt', 'graph' => NULL, 'usedBy' => [new Reports\Referrer('Home', self::url('/home'), NULL), new Reports\Referrer('About', self::url('/about'), NULL)]],
      ],
      row: static fn(object $file): array => ['label' => Export\ExportLink::of($file->label, $file->graph), 'used-by' => Export\ExportTable::referrers($file->usedBy)],
    );
    $sheet = self::sheet($table);

    self::assertSame('a.txt', $sheet->getCell('A2')->getValue());
    self::assertSame('https://example.com/graph/a', $sheet->getCell('A2')->getHyperlink()->getUrl());
    self::assertSame(Export\Xlsx\XlsxFormat::LINK_COLOUR, $sheet->getStyle('A2')->getFont()->getColor()->getRGB());
    self::assertSame('https://example.com/home', $sheet->getCell('B2')->getHyperlink()->getUrl());
    self::assertFalse($sheet->getCell('A3')->hasHyperlink());
    self::assertSame('https://example.com/graph/contact', $sheet->getCell('B3')->getHyperlink()->getUrl());
    self::assertSame("Home\nAbout", $sheet->getCell('B4')->getValue());
    self::assertFalse($sheet->getCell('B4')->hasHyperlink());

    // CSV has the text of the linked values.
    self::assertSame([['a.txt', 'Home'], ['b.txt', 'Contact'], ['c.txt', "Home\nAbout"]], [...$table->rows()]);
  }

  /**
   * Tests that each value of a categorical column has a colour.
   *
   * The colours are in order of the first row of each value. A column that is not categorical has no colour.
   */
  public function testCategories(): void {
    $table = new Export\ExportTable(
      columns: ['label' => 'Media', 'bundle' => 'Media type'],
      entries: [
        (object) ['label' => 'A', 'bundle' => 'image'],
        (object) ['label' => 'B', 'bundle' => 'document'],
        (object) ['label' => 'C', 'bundle' => 'image'],
        (object) ['label' => 'D', 'bundle' => NULL],
      ],
      row: static fn(object $media): array => ['label' => $media->label, 'bundle' => $media->bundle],
      categorical: ['bundle'],
    );
    $sheet = self::sheet($table);

    $fill = static fn(string $cell): ?string => $sheet->getStyle($cell)->getFill()->getFillType() === Fill::FILL_SOLID ? $sheet->getStyle($cell)->getFill()->getStartColor()->getRGB() : NULL;
    self::assertSame(Export\Xlsx\XlsxFormat::CATEGORY_FILLS[0], $fill('B2'));
    self::assertSame(Export\Xlsx\XlsxFormat::CATEGORY_FILLS[1], $fill('B3'));
    self::assertSame(Export\Xlsx\XlsxFormat::CATEGORY_FILLS[0], $fill('B4'));
    self::assertNull($fill('B5'));
    self::assertNull($fill('A2'));
  }

  /**
   * Creates a URL of a page of the site, with an absolute URL on example.com.
   */
  private static function url(string $path): Url {
    $url = Url::fromUri('base:' . $path);
    $url->setUnroutedUrlAssembler(new class implements UnroutedUrlAssemblerInterface {

      /**
       * @param string $uri
       *   The base: URI.
       * @param array<string, mixed> $options
       *   The options.
       * @param bool $collect_bubbleable_metadata
       *   Whether to return a GeneratedUrl.
       */
      public function assemble($uri, array $options = [], $collect_bubbleable_metadata = FALSE): GeneratedUrl|string {
        $url = (($options['absolute'] ?? FALSE) === TRUE ? 'https://example.com' : '') . \substr($uri, \strlen('base:'));
        return $collect_bubbleable_metadata ? (new GeneratedUrl())->setGeneratedUrl($url) : $url;
      }

    });

    return $url;
  }

  /**
   * Writes a table as XLSX, then reads the sheet back.
   *
   * @param Export\ExportTable<object> $table
   *   The table.
   */
  private static function sheet(Export\ExportTable $table): Worksheet {
    $stream = fopen('php://memory', 'w+b');
    (new Export\Xlsx\XlsxFormat())->write($table, $stream);
    rewind($stream);
    $file = tempnam(\sys_get_temp_dir(), 'auditfiles');
    try {
      file_put_contents($file, stream_get_contents($stream));
      return (new Xlsx())->load($file)->getActiveSheet();
    }
    finally {
      unlink($file);
    }
  }

}
