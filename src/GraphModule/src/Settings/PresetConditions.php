<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;

/**
 * Stores the conditions a node must match for a saved preset to apply.
 *
 * Each condition is a node property and the value the property must have (Condition::eq()). The conditions are joined
 * by AND or OR (Conjunction). A saved preset (GraphPreset) without conditions applies to every node.
 *
 * Config stores the conditions as a group (`graph.condition_group`), e.g. `{conjunction: and, conditions: [...],
 * groups: []}`. Each condition is stored as `{property: bundle, value: article}`. A value keeps the type YAML gives it:
 * `true` is a boolean, `1` is a number, and `'1'` is a string.
 *
 * @todo Evaluate the nested groups, each joined to the conditions as one condition, for conditions such as
 *   (A AND B) OR C. Edit the groups on the preset form (GraphPresetForm). The config schema already supports groups.
 *   Until then, the groups are kept as saved (toConfig()), but not evaluated (matches()).
 *
 * @phpstan-type ConditionArray array{property: string, value: bool|int|float|string}
 * @phpstan-type GroupArray array{conjunction: string, conditions: list<ConditionArray>, groups: list<array<mixed>>}
 */
final readonly class PresetConditions {

  /**
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions, each built with Condition::eq().
   * @param \Drupal\graph\Settings\Conjunction $conjunction
   *   How the conditions are joined.
   * @param list<array<mixed>> $groups
   *   The nested groups, as config stores them. The groups are kept, but not evaluated yet.
   */
  public function __construct(
    public array $conditions = [],
    public Conjunction $conjunction = Conjunction::And,
    public array $groups = [],
  ) {
  }

  /**
   * Gets the conditions of a group in config.
   *
   * Items that are not conditions are skipped. An unknown conjunction becomes AND.
   */
  public static function fromConfig(mixed $group): self {
    $group = \is_array($group) ? $group : [];
    $conditions = $group['conditions'] ?? NULL;
    $conjunction = $group['conjunction'] ?? NULL;
    $groups = \is_array($group['groups'] ?? NULL) ? \array_filter($group['groups'], \is_array(...)) |> \array_values(...) : [];

    $list = [];
    foreach (\is_array($conditions) ? $conditions : [] as $condition) {
      $property = \is_array($condition) ? $condition['property'] ?? NULL : NULL;
      $value = \is_array($condition) ? $condition['value'] ?? NULL : NULL;
      if (!\is_string($property) || !\is_scalar($value)) {
        continue;
      }
      try {
        $list[] = Filter\Condition::eq($property, $value);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
    }

    return new self(
      conditions: $list,
      conjunction: Conjunction::tryFrom(\is_string($conjunction) ? $conjunction : '') ?? Conjunction::And,
      groups: $groups,
    );
  }

  /**
   * Converts the conditions to a config group.
   *
   * @return GroupArray
   *   The conjunction, the property and value of each condition, and the nested groups as read.
   */
  public function toConfig(): array {
    return [
      'conjunction' => $this->conjunction->value,
      'conditions' => \array_map(static function (Filter\Condition $condition): array {
        \assert(\is_scalar($condition->value));

        return ['property' => $condition->prop, 'value' => $condition->value];
      }, $this->conditions),
      'groups' => $this->groups,
    ];
  }

  /**
   * Checks whether there are no conditions, so the preset applies to every node.
   *
   * Groups are not evaluated yet, so groups are not counted.
   */
  public function isEmpty(): bool {
    return $this->conditions === [];
  }

  /**
   * Checks whether a node with the given props matches the conditions.
   *
   * With AND, every condition must match. With OR, at least one condition must match. With no conditions, the result is
   * TRUE. The nested groups are not evaluated yet (see the @todo on PresetConditions).
   */
  public function matches(Props\PropsInterface $props): bool {
    if ($this->isEmpty()) {
      return TRUE;
    }
    $met = static fn (Filter\Condition $condition): bool => $condition->matches($props->get($condition->prop));

    return match ($this->conjunction) {
      Conjunction::And => \array_all($this->conditions, $met),
      Conjunction::Or => \array_any($this->conditions, $met),
    };
  }

  /**
   * Formats a condition value as a line of text, e.g. `article`, `true` or `'1'`.
   */
  public static function formatValue(bool|int|float|string $value): string {
    return \trim(Yaml::encode($value));
  }

  /**
   * Parses a condition value from a line of text, with the type YAML gives it.
   *
   * @throws \InvalidArgumentException
   *   When the text is not a string, number or boolean.
   */
  public static function parseValue(string $text): bool|int|float|string {
    try {
      $value = Yaml::decode($text);
    }
    catch (InvalidDataTypeException $e) {
      throw new \InvalidArgumentException($e->getMessage(), previous: $e);
    }
    if (!\is_scalar($value)) {
      throw new \InvalidArgumentException('A value must be a string, number or boolean.');
    }

    return $value;
  }

}
