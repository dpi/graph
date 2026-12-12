<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Drupal\graph\Element\GraphProps;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests a GraphProps field as text.
 *
 * The text is split into items at each comma outside a quoted value. Each item is a pair of a property and a value,
 * typed as in YAML. Pairs are formatted back as text.
 */
#[CoversClass(GraphProps::class)]
#[Group('graph')]
final class GraphPropsTest extends UnitTestCase {

  /**
   * @param string $text
   *   The text.
   * @param list<string> $items
   *   The expected items.
   */
  #[DataProvider('texts')]
  public function testItems(string $text, array $items): void {
    self::assertSame($items, GraphProps::items($text));
  }

  /**
   * @return array<string, array{string, list<string>}>
   *   Each text, with the items of the text.
   */
  public static function texts(): array {
    return [
      'none' => ['', []],
      'empty items' => [' , ,', []],
      'pairs' => ['type: node,bundle:article ,  published: true', ['type: node', 'bundle:article', 'published: true']],
      'a quoted comma' => ["title: 'a, b', id: \"1, 2\"", ["title: 'a, b'", 'id: "1, 2"']],
      'an escaped quote' => ['title: "a \", b", type: node', ['title: "a \", b"', 'type: node']],
      'a quote in a plain value' => ["title: it's, type: node", ["title: it's", 'type: node']],
      'a colon in a value' => ['uri: public://a.jpg, type: file', ['uri: public://a.jpg', 'type: file']],
    ];
  }

  /**
   * Items are pairs.
   */
  public function testPairs(): void {
    self::assertSame(['property' => 'bundle', 'value' => 'article'], GraphProps::pair('bundle:article'));
    self::assertSame(['property' => 'published', 'value' => TRUE], GraphProps::pair(' published : true'));
    self::assertSame(['property' => 'id', 'value' => 12], GraphProps::pair('id: 12'));
    self::assertSame(['property' => 'id', 'value' => '12'], GraphProps::pair("id: '12'"));
    self::assertSame(['property' => 'uri', 'value' => 'public://a.jpg'], GraphProps::pair('uri: public://a.jpg'));
    self::assertSame(['property' => 'title', 'value' => 'a, b'], GraphProps::pair("title: 'a, b'"));
    self::assertSame(['property' => 'field-name', 'value' => 'x'], GraphProps::pair('field-name: x'));
  }

  /**
   * Items that are not pairs are rejected.
   */
  #[DataProvider('notPairs')]
  public function testNotPairs(string $item): void {
    $this->expectException(\InvalidArgumentException::class);
    GraphProps::pair($item);
  }

  /**
   * @return array<string, array{string}>
   *   Each item that is not a pair.
   */
  public static function notPairs(): array {
    return [
      'no colon' => ['bundle'],
      'no property' => [': article'],
      'no value' => ['bundle:'],
      'a list' => ['bundle: [a, b]'],
      'a mapping' => ['bundle: {a: b}'],
    ];
  }

  /**
   * Pairs are formatted as text.
   */
  public function testFormat(): void {
    $pairs = [
      ['property' => 'bundle', 'value' => 'article'],
      ['property' => 'published', 'value' => TRUE],
      ['property' => 'id', 'value' => '12'],
      ['property' => 'title', 'value' => 'a, b'],
      ['property' => 'not', 'value' => ['a pair']],
    ];
    $text = GraphProps::format($pairs);
    self::assertSame("bundle: article, published: true, id: '12', title: 'a, b'", $text);
    self::assertSame(\array_slice($pairs, 0, 4), \array_map(GraphProps::pair(...), GraphProps::items($text)));
  }

}
