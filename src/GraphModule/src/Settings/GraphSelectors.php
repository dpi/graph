<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Filter;
use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;

/**
 * Converts selectors to and from config and text.
 *
 * Config stores a Selector as a mapping of property names to values: `{type: node, bundle: article}`. As a line of
 * text, a selector is the same mapping without the braces: `type: node, bundle: article`.
 *
 * @phpstan-import-type PropsArray from \Dpi\Graph\Props\PropsInterface
 */
final class GraphSelectors {

  /**
   * Gets the selectors in a config list.
   *
   * Items that are not selectors are skipped.
   *
   * @phpstan-return list<\Dpi\Graph\Filter\Selector>
   */
  public static function fromConfig(mixed $value): array {
    $selectors = [];
    foreach (\is_array($value) ? $value : [] as $props) {
      try {
        $selectors[] = Filter\Selector::ofProps(\is_array($props) ? $props : []);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
    }

    return $selectors;
  }

  /**
   * Converts selectors to config, without duplicates.
   *
   * @phpstan-param list<\Dpi\Graph\Filter\Selector> $selectors
   *
   * @return list<PropsArray>
   *   The properties of each selector.
   */
  public static function toConfig(array $selectors): array {
    $unique = [];
    foreach ($selectors as $selector) {
      $unique[$selector->key()] ??= $selector->props->toArray();
    }

    return \array_values($unique);
  }

  /**
   * Formats a selector as a line of text, e.g. `type: node, bundle: article`.
   */
  public static function format(Filter\Selector $selector): string {
    $pairs = [];
    foreach ($selector->props as $prop => $value) {
      $pairs[] = $prop . ': ' . \trim(Yaml::encode($value));
    }

    return \implode(', ', $pairs);
  }

  /**
   * Parses a selector from a line of text.
   *
   * @throws \InvalidArgumentException
   *   When the line is not a selector.
   */
  public static function parse(string $line): Filter\Selector {
    try {
      $props = Yaml::decode('{' . $line . '}');
    }
    catch (InvalidDataTypeException $e) {
      throw new \InvalidArgumentException($e->getMessage(), previous: $e);
    }

    return Filter\Selector::ofProps(\is_array($props) ? $props : []);
  }

}
