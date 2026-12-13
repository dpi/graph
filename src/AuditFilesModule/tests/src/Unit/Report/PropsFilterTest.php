<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the props filter of a report.
 *
 * The filter is read from the page URL. A node matches a prop when the node has any one of the values of the prop. A
 * node must match every prop. The filter is written back as the URL query.
 */
#[Attributes\CoversClass(Reports\PropsFilter::class)]
#[Attributes\CoversClass(Reports\ReportQuery::class)]
#[Attributes\Group('auditfiles')]
final class PropsFilterTest extends TestCase {

  /**
   * Tests that an item of the URL filter that is not a pair is skipped.
   */
  public function testFromQuery(): void {
    $filter = Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => "bundle: image, not a pair, id: '12', : x"]);
    self::assertSame([['property' => 'bundle', 'value' => 'image'], ['property' => 'id', 'value' => '12']], $filter->pairs);
    self::assertSame([Reports\PropsFilter::QUERY_KEY => "bundle: image, id: '12'"], $filter->query());

    foreach ([[], [Reports\PropsFilter::QUERY_KEY => ''], [Reports\PropsFilter::QUERY_KEY => ['bundle: image']], [Reports\PropsFilter::QUERY_KEY => 'not a pair']] as $query) {
      $empty = Reports\PropsFilter::fromQuery($query);
      self::assertTrue($empty->isEmpty());
      self::assertSame([], $empty->conditions());
      self::assertSame([], $empty->query());
    }
  }

  /**
   * Tests the conditions of the pairs.
   *
   * The pairs of a prop are one condition, of one value or any one of several values. Each value is in the condition
   * once. The conditions are in the order that each prop first appears.
   */
  public function testConditions(): void {
    $conditions = Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => 'type: media, bundle: image, bundle: document, bundle: image'])->conditions();
    self::assertEquals([Filter\Condition::eq('type', 'media'), Filter\Condition::in('bundle', ['image', 'document'])], $conditions);

    $query = new Reports\ReportQuery(conditions: $conditions);
    self::assertTrue($query->matches(Props\Props::of(['type' => 'media', 'bundle' => 'document'])));
    self::assertFalse($query->matches(Props\Props::of(['type' => 'media', 'bundle' => 'video'])));
    self::assertFalse($query->matches(Props\Props::of(['type' => 'file', 'bundle' => 'image'])));
    self::assertFalse($query->matches(Props\Props::of(['bundle' => 'image'])));
    self::assertTrue((new Reports\ReportQuery())->matches(Props\Props::of([])));
  }

}
