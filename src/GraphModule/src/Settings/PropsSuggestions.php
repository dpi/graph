<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Source;

/**
 * Suggests node props for the text typed in a GraphProps field.
 *
 * The suggestions come from the facets the graph sources suggest (GraphFacets). Each suggestion is a Tom Select option
 * in one of these groups:
 *
 * - Before a colon (`bun`, or nothing typed): the selector properties of the facets with a name starting with the text
 *   (`properties`), and the facets with the text in the label or in the pairs (`facets`). Choosing a property fills in
 *   the property and a colon. Choosing a facet adds every pair of the facet selector.
 * - After a colon (`bundle: ar`): the values of the property in the facet selectors, where the formatted value or the
 *   facet label contains the text after the colon (`values`). Each value is a pair, described by the labels of the
 *   facets with that pair.
 *
 * @phpstan-type SuggestionArray array{value: string, text: string, group: string, description?: string, property?: string, pairs?: list<string>}
 */
final readonly class PropsSuggestions {

  /**
   * The most suggestions in each group.
   */
  public const LIMIT = 20;

  public function __construct(
    private GraphFacets $facets,
  ) {
  }

  /**
   * Suggests properties and facets for the text typed, or values after a colon.
   *
   * @return list<SuggestionArray>
   *   The suggestions, as Tom Select options.
   */
  public function suggest(string $text): array {
    $colon = \strpos($text, ':');
    if ($colon !== FALSE) {
      return $this->values(\trim(\substr($text, 0, $colon)), \trim(\substr($text, $colon + 1)));
    }
    $text = \mb_strtolower(\trim($text));

    return [...$this->properties($text), ...$this->facetSuggestions($text)];
  }

  /**
   * Suggests the selector properties of the facets with a name starting with the text.
   *
   * The properties stay in the order the facets have them.
   *
   * @phpstan-return list<SuggestionArray>
   */
  private function properties(string $text): array {
    $properties = [];
    foreach ($this->every($this->facets->all()) as $facet) {
      foreach ($facet->selector->props as $property => $value) {
        $property = (string) $property;
        if (\str_starts_with(\mb_strtolower($property), $text)) {
          $properties[$property] ??= ['value' => 'property-' . $property, 'text' => $property, 'group' => 'properties', 'property' => $property];
        }
      }
    }

    return \array_slice(\array_values($properties), 0, self::LIMIT);
  }

  /**
   * Suggests the facets with the text in the label, in the broader facet label, or in the pairs.
   *
   * @phpstan-return list<SuggestionArray>
   */
  private function facetSuggestions(string $text): array {
    $suggestions = [];
    foreach ($this->every($this->facets->all()) as $facet) {
      $pairs = self::pairs($facet);
      $label = $this->facets->selectorLabel($facet->selector);
      if ($pairs === [] || !\str_contains(\mb_strtolower($label . ' ' . \implode(', ', $pairs)), $text)) {
        continue;
      }
      $suggestions[] = [
        'value' => 'facet-' . $facet->selector->key(),
        'text' => $label,
        'group' => 'facets',
        'description' => \implode(', ', $pairs),
        'pairs' => $pairs,
      ];
      if (\count($suggestions) === self::LIMIT) {
        break;
      }
    }

    return $suggestions;
  }

  /**
   * Suggests the values of a property in the facet selectors.
   *
   * Each value is a pair, kept when the formatted value or the facet label contains the text. The labels of every facet
   * with the pair become the description of the pair.
   *
   * @phpstan-return list<SuggestionArray>
   */
  private function values(string $property, string $text): array {
    $text = \mb_strtolower($text);
    /** @var array<string, list<string>> $labels */
    $labels = [];
    foreach ($this->every($this->facets->all()) as $facet) {
      $value = $facet->selector->props->toArray()[$property] ?? NULL;
      if (!\is_scalar($value)) {
        continue;
      }
      $pair = $property . ': ' . PresetConditions::formatValue($value);
      $label = $this->facets->selectorLabel($facet->selector);
      if ($text !== '' && !\str_contains(\mb_strtolower(PresetConditions::formatValue($value) . ' ' . $label), $text)) {
        continue;
      }
      $labels[$pair] ??= [];
      if (!\in_array($label, $labels[$pair], TRUE)) {
        $labels[$pair][] = $label;
      }
    }

    $suggestions = [];
    foreach (\array_slice($labels, 0, self::LIMIT, TRUE) as $pair => $pairLabels) {
      $suggestions[] = ['value' => $pair, 'text' => $pair, 'group' => 'values', 'description' => \implode(', ', $pairLabels)];
    }

    return $suggestions;
  }

  /**
   * Gets every facet, each facet before the narrower facets.
   *
   * @phpstan-return \Generator<\Dpi\Graph\Source\Facet\Facet>
   */
  private function every(Source\Facet\Facets $facets): \Generator {
    foreach ($facets as $facet) {
      yield $facet;
      yield from $this->every($facet->children);
    }
  }

  /**
   * Gets the facet selector as pairs, e.g. `type: node`.
   *
   * The result is empty when a value is not a string, number or boolean.
   *
   * @phpstan-return list<string>
   */
  private static function pairs(Source\Facet\Facet $facet): array {
    $pairs = [];
    foreach ($facet->selector->props as $property => $value) {
      if (!\is_scalar($value)) {
        return [];
      }
      $pairs[] = $property . ': ' . PresetConditions::formatValue($value);
    }

    return $pairs;
  }

}
