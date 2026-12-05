<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Dpi\Graph\Filter;
use Drupal\graph\Element\GraphProps;

/**
 * A report filter by the props of the entry nodes.
 *
 * The filter is in the page URL, such as `?props=bundle: image`. The filter has the pairs of a node props field
 * (GraphProps), as the report filter form (ReportFilterForm) sets the pairs.
 *
 * The pairs of one prop become one condition (conditions()), which matches any one of the values. For example,
 * `bundle` is `image` or `document`. A node must match the conditions of every prop. So `type: media, bundle: image,
 * bundle: document` matches media of either bundle.
 *
 * @phpstan-import-type PairArray from \Drupal\graph\Element\GraphProps
 *
 * @internal
 */
final readonly class PropsFilter implements QueryFilterInterface {

  /**
   * The key of the filter in the URL query of a page.
   */
  public const QUERY_KEY = 'props';

  /**
   * @param list<PairArray> $pairs
   *   The pairs, each `['property' => 'bundle', 'value' => 'image']`.
   */
  public function __construct(
    public array $pairs = [],
  ) {
  }

  /**
   * Reads the filter from the URL query of a page.
   *
   * An item that is not a pair is skipped.
   *
   * @param array<mixed> $query
   *   The query.
   */
  public static function fromQuery(array $query): static {
    $text = $query[self::QUERY_KEY] ?? NULL;
    $pairs = [];
    foreach (GraphProps::items(\is_string($text) ? $text : '') as $item) {
      try {
        $pairs[] = GraphProps::pair($item);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
    }

    return new self(pairs: $pairs);
  }

  public function isEmpty(): bool {
    return $this->pairs === [];
  }

  /**
   * Builds a condition for each prop of the pairs.
   *
   * The conditions are in the order that each prop first appears. A prop with one pair is equal to the value. A prop
   * with several pairs is any one of the values.
   *
   * @return list<\Dpi\Graph\Filter\Condition>
   *   The conditions.
   */
  public function conditions(): array {
    /** @var array<string, list<bool|int|float|string>> $values */
    $values = [];
    foreach ($this->pairs as ['property' => $property, 'value' => $value]) {
      $values[$property] ??= [];
      if (!\in_array($value, $values[$property], TRUE)) {
        $values[$property][] = $value;
      }
    }

    $conditions = [];
    foreach ($values as $property => $each) {
      $conditions[] = \count($each) === 1 ? Filter\Condition::eq((string) $property, $each[0]) : Filter\Condition::in((string) $property, $each);
    }

    return $conditions;
  }

  /**
   * Builds the URL query of the filter.
   *
   * @return array<string, string>
   *   The query, or an empty array without pairs.
   */
  public function query(): array {
    return $this->isEmpty() ? [] : [self::QUERY_KEY => GraphProps::format($this->pairs)];
  }

}
