<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report;

use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the report query.
 *
 * The query selects a page of entries, and counts the page from a total.
 */
#[Attributes\CoversClass(Reports\ReportQuery::class)]
#[Attributes\Group('auditfiles')]
final class ReportQueryTest extends TestCase {

  /**
   * Tests a page of entries.
   *
   * A page has the entries after the offset, up to the limit. The page size is counted without the entries.
   */
  public function testPage(): void {
    $entries = ['a', 'b', 'c', 'd', 'e'];
    self::assertSame(['a', 'b', 'c', 'd', 'e'], (new Reports\ReportQuery())->slice($entries));
    self::assertSame(5, (new Reports\ReportQuery())->size(5));
    self::assertSame(['c', 'd'], Reports\ReportQuery::page(1, 2)->slice($entries));
    self::assertSame(2, Reports\ReportQuery::page(1, 2)->size(5));
    self::assertSame(['e'], Reports\ReportQuery::page(2, 2)->slice($entries));
    self::assertSame(1, Reports\ReportQuery::page(2, 2)->size(5));
    self::assertSame([], Reports\ReportQuery::page(3, 2)->slice($entries));
    self::assertSame(0, Reports\ReportQuery::page(3, 2)->size(5));
  }

  /**
   * Tests that a limit is at least 1.
   */
  public function testLimit(): void {
    $this->expectException(\InvalidArgumentException::class);
    new Reports\ReportQuery(limit: 0);
  }

  /**
   * Tests that an offset is at least 0.
   */
  public function testOffset(): void {
    $this->expectException(\InvalidArgumentException::class);
    new Reports\ReportQuery(offset: -1);
  }

}
