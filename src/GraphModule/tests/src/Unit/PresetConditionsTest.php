<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Drupal\graph\Settings\Conjunction;
use Drupal\graph\Settings\PresetConditions;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the conditions of a preset.
 *
 * With AND, every condition must match. With OR, at least one must match. Without conditions, every node matches.
 * Conditions are read from config, skipping items that are not conditions, and written back. Values are typed as in
 * YAML.
 */
#[CoversClass(PresetConditions::class)]
#[Group('graph')]
final class PresetConditionsTest extends UnitTestCase {

  /**
   * AND needs every condition.
   */
  public function testAnd(): void {
    $conditions = new PresetConditions([Filter\Condition::eq('type', 'node'), Filter\Condition::eq('bundle', 'article')], Conjunction::And);
    self::assertTrue($conditions->matches(Props\Props::of(['type' => 'node', 'bundle' => 'article'])));
    self::assertFalse($conditions->matches(Props\Props::of(['type' => 'node', 'bundle' => 'page'])));
    self::assertFalse($conditions->matches(Props\Props::of([])));
  }

  /**
   * OR needs at least one condition.
   */
  public function testOr(): void {
    $conditions = new PresetConditions([Filter\Condition::eq('bundle', 'article'), Filter\Condition::eq('bundle', 'page')], Conjunction::Or);
    self::assertTrue($conditions->matches(Props\Props::of(['type' => 'node', 'bundle' => 'page'])));
    self::assertFalse($conditions->matches(Props\Props::of(['type' => 'node', 'bundle' => 'event'])));
  }

  /**
   * No conditions apply to every node.
   */
  public function testNoConditions(): void {
    foreach (Conjunction::cases() as $conjunction) {
      $conditions = new PresetConditions([], $conjunction);
      self::assertTrue($conditions->isEmpty());
      self::assertTrue($conditions->matches(Props\Props::of([])));
    }
  }

  /**
   * The conditions are read from and written to config.
   */
  public function testConfig(): void {
    $group = ['conjunction' => 'and', 'conditions' => [['property' => 'bundle', 'value' => 'page']], 'groups' => []];
    $conditions = PresetConditions::fromConfig([
      'conjunction' => 'or',
      'conditions' => [
        ['property' => 'type', 'value' => 'node'],
        ['property' => 'published', 'value' => TRUE],
        // Items that are not conditions.
        ['property' => 'no value'],
        ['value' => 'no property'],
        ['property' => 'list', 'value' => ['a']],
        'text',
      ],
      'groups' => [$group, 'not a group'],
    ]);
    self::assertSame(Conjunction::Or, $conditions->conjunction);
    self::assertSame([
      'conjunction' => 'or',
      'conditions' => [
        ['property' => 'type', 'value' => 'node'],
        ['property' => 'published', 'value' => TRUE],
      ],
      // Kept as read.
      'groups' => [$group],
    ], $conditions->toConfig());

    self::assertSame(Conjunction::And, PresetConditions::fromConfig(['conjunction' => 'xor'])->conjunction);
    self::assertTrue(PresetConditions::fromConfig(NULL)->isEmpty());
    self::assertSame(['conjunction' => 'and', 'conditions' => [], 'groups' => []], PresetConditions::fromConfig(NULL)->toConfig());
  }

  /**
   * Values are typed as in YAML.
   */
  public function testValueTypes(): void {
    self::assertSame('article', PresetConditions::parseValue('article'));
    self::assertTrue(PresetConditions::parseValue('true'));
    self::assertSame(12, PresetConditions::parseValue('12'));
    self::assertSame('12', PresetConditions::parseValue("'12'"));
    foreach (['article', TRUE, 12, '12'] as $value) {
      self::assertSame($value, PresetConditions::parseValue(PresetConditions::formatValue($value)));
    }

    $this->expectException(\InvalidArgumentException::class);
    PresetConditions::parseValue('[a, b]');
  }

}
