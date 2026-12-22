<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report;

use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests a page of report entries.
 *
 * The collection counts the entries without building the entries, and builds
 * the entries once.
 */
#[Attributes\CoversClass(Reports\EntryCollection::class)]
#[Attributes\Group('auditfiles')]
final class EntryCollectionTest extends TestCase {

  /**
   * Tests that the total and the page count are counted without building the entries.
   *
   * The total is counted once. The page count is the part of the total on the page.
   */
  public function testCount(): void {
    $counted = 0;
    $entries = new Reports\ManagedNotUsed\ManagedNotUsedFileCollection(
      query: Reports\ReportQuery::page(1, 2),
      count: static function () use (&$counted): int {
        $counted++;
        return 3;
      },
      build: static fn(): array => self::fail('The entries are not built.'),
    );

    self::assertSame(3, $entries->total());
    self::assertCount(1, $entries);
    self::assertSame(1, $counted);
  }

  /**
   * Tests that the entries are built once, with the total.
   *
   * Once built, the total and the page count come from the build, without counting again.
   */
  public function testEntries(): void {
    $built = 0;
    $files = [self::file('1'), self::file('2')];
    $entries = new Reports\ManagedNotUsed\ManagedNotUsedFileCollection(
      query: Reports\ReportQuery::page(0, 2),
      count: static fn(): int => self::fail('The entries are not counted.'),
      build: static function () use (&$built, $files): array {
        $built++;
        return [5, $files];
      },
    );

    self::assertSame($files, $entries->entries());
    self::assertSame($files, \iterator_to_array($entries));
    self::assertSame(5, $entries->total());
    self::assertCount(2, $entries);
    self::assertSame(1, $built);
  }

  private static function file(string $id): Reports\ManagedNotUsed\ManagedNotUsedFile {
    return new Reports\ManagedNotUsed\ManagedNotUsedFile(
      fileId: $id,
      label: 'file-' . $id . '.pdf',
      uri: 'public://file-' . $id . '.pdf',
      url: NULL,
      graph: NULL,
    );
  }

}
