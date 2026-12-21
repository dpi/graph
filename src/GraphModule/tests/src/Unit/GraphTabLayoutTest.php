<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the layout of the Graph tab.
 */
#[CoversClass(GraphTabLayout::class)]
#[CoversClass(GraphTabBlock::class)]
#[Group('graph')]
final class GraphTabLayoutTest extends UnitTestCase {

  /**
   * Tests the default layout.
   */
  public function testDefaults(): void {
    self::assertSame("map\nused-by, uses\nnode-properties\nedge-properties-out | edge-properties-in", GraphTabLayout::defaults()->toText());
    self::assertSame([
      ['columns' => [['map']]],
      ['columns' => [['used-by', 'uses']]],
      ['columns' => [['node-properties']]],
      ['columns' => [['edge-properties-out'], ['edge-properties-in']]],
    ], GraphTabLayout::defaults()->toConfig());
  }

  /**
   * Text is read as sections, columns and blocks, and written back the same.
   */
  public function testText(): void {
    $layout = GraphTabLayout::fromText("map\n\n used-by|uses \r\nnode-properties |\nedge-properties-in,edge-properties-out ");
    self::assertSame([
      [[GraphTabBlock::Map]],
      [[GraphTabBlock::UsedBy], [GraphTabBlock::Uses]],
      [[GraphTabBlock::NodeProperties], []],
      [[GraphTabBlock::EdgePropertiesIn, GraphTabBlock::EdgePropertiesOut]],
    ], $layout->sections);
    self::assertSame("map\nused-by | uses\nnode-properties |\nedge-properties-in, edge-properties-out", $layout->toText());
    self::assertEquals($layout, GraphTabLayout::fromText($layout->toText()));
    self::assertEquals([[[], [GraphTabBlock::Map, GraphTabBlock::Uses]]], GraphTabLayout::fromText('| map, uses')->sections);
  }

  /**
   * A section with no block is dropped, and an empty text is a layout of no sections.
   */
  public function testEmptySections(): void {
    self::assertSame([[[GraphTabBlock::Uses]]], GraphTabLayout::fromText("|\nuses\n , ")->sections);
    self::assertSame([], GraphTabLayout::fromText('')->sections);
    self::assertSame([], GraphTabLayout::fromConfig([])->sections);
  }

  /**
   * Text that is not a layout is refused.
   */
  #[DataProvider('providerInvalidText')]
  public function testInvalidText(string $text, string $message): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    GraphTabLayout::fromText($text);
  }

  /**
   * @return iterable<string, array{string, string}>
   *   The text, and the start of the error.
   */
  public static function providerInvalidText(): iterable {
    yield 'unknown block' => ["map\ntable", 'table is not a block. The blocks are map, used-by, uses, node-properties, edge-properties-out, edge-properties-in.'];
    yield 'block twice' => ["uses\nmap | uses", 'The block uses is in the layout twice.'];
    yield 'block twice in a column' => ['map, map', 'The block map is in the layout twice.'];
    yield 'three columns' => ['map | uses | used-by', 'A section has one or 2 columns, not 3.'];
  }

  /**
   * Config is read leniently: unknown blocks, repeated blocks and columns past the second are skipped.
   */
  public function testConfig(): void {
    $layout = GraphTabLayout::fromConfig([
      ['columns' => [['map', 'table'], ['uses'], ['used-by']]],
      ['columns' => [['uses', 'node-properties']]],
      ['columns' => [['properties', 'edge-properties'], ['edge-properties-out', 'edge-properties-in']]],
      ['columns' => 'map'],
      'section',
    ]);
    self::assertSame([
      [[GraphTabBlock::Map], [GraphTabBlock::Uses]],
      [[GraphTabBlock::NodeProperties]],
      [[], [GraphTabBlock::EdgePropertiesOut, GraphTabBlock::EdgePropertiesIn]],
    ], $layout->sections);
    self::assertSame([
      ['columns' => [['map'], ['uses']]],
      ['columns' => [['node-properties']]],
      ['columns' => [[], ['edge-properties-out', 'edge-properties-in']]],
    ], $layout->toConfig());
    self::assertEquals($layout, GraphTabLayout::fromConfig($layout->toConfig()));
  }

  /**
   * A preset saved before presets had a layout has the defaults.
   */
  public function testConfigMissing(): void {
    self::assertEquals(GraphTabLayout::defaults(), GraphTabLayout::fromConfig(NULL));
  }

  /**
   * A section needs a column.
   */
  public function testCreateNoColumns(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('A section has one or 2 columns, not 0.');
    GraphTabLayout::create([[]]);
  }

  /**
   * Each block has a label.
   */
  public function testLabels(): void {
    self::assertSame(['Map', 'Used by', 'Uses', 'Node properties', 'Edge properties out', 'Edge properties in'], \array_map(static fn (GraphTabBlock $block): string => $block->label()->getUntranslatedString(), GraphTabBlock::cases()));
  }

}
