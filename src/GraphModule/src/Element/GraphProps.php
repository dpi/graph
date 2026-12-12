<?php

declare(strict_types=1);

namespace Drupal\graph\Element;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element\Textfield;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Settings\PresetConditions;

/**
 * Provides a text field of node props, shown as one tag per pair.
 *
 * Each pair is a property and a value, e.g. `bundle: article`.
 *
 * The user types a pair (`bundle: article`, or `bundle:article`), or chooses a suggestion. The suggestions come from
 * the facets the graph sources suggest (PropsSuggestions): a property, then a value of the property, or a facet, which
 * adds every pair of the facet selector. A value is typed as in YAML: `true` is a boolean, `1` is a number, and `'1'`
 * is a string. The same property can be in two pairs.
 *
 * Without JS, the field is a text field with the pairs separated by commas: `bundle: article, published: true`. The JS
 * (graph-props.js, with Tom Select) shows the same text as tags, so the server reads the same text either way.
 *
 * Properties:
 * - #default_value: the pairs, each `['property' => 'bundle', 'value' => 'article']`.
 *
 * Once validated, the value is the pairs, in the same shape.
 *
 * @code
 * $form['conditions'] = [
 *   '#type' => 'graph_props',
 *   '#title' => $this->t('Properties'),
 *   '#default_value' => [['property' => 'bundle', 'value' => 'article']],
 * ];
 * @endcode
 *
 * @phpstan-type PairArray array{property: string, value: bool|int|float|string}
 */
#[FormElement('graph_props')]
final class GraphProps extends Textfield {

  /**
   * @return array<string, mixed>
   *   The element defaults.
   */
  public function getInfo(): array {
    return [
      '#maxlength' => NULL,
      '#element_validate' => [[self::class, 'validateProps']],
      '#pre_render' => [
        [self::class, 'preRenderProps'],
        [self::class, 'preRenderTextfield'],
        [self::class, 'preRenderGroup'],
      ],
    ] + parent::getInfo();
  }

  /**
   * Gets the element value as text.
   *
   * Before the form is submitted, the value is the default pairs as text. After, the value is the submitted text.
   * $input is the submitted text, or FALSE for none.
   *
   * @phpstan-param array<mixed> $element
   */
  public static function valueCallback(&$element, $input, FormStateInterface $form_state): mixed {
    if ($input === FALSE) {
      $default = $element['#default_value'] ?? [];

      return self::format(\is_array($default) ? $default : []);
    }

    return parent::valueCallback($element, $input, $form_state);
  }

  /**
   * Converts the text to pairs for the form value.
   *
   * The error names the first item in the text that is not a pair.
   *
   * @phpstan-param array<mixed> $element
   * @phpstan-param array<mixed> $complete_form
   */
  public static function validateProps(array &$element, FormStateInterface $form_state, array &$complete_form): void {
    $pairs = [];
    foreach (self::items(\is_string($element['#value'] ?? NULL) ? $element['#value'] : '') as $item) {
      try {
        $pairs[] = self::pair($item);
      }
      catch (\InvalidArgumentException $e) {
        $form_state->setError($element, new TranslatableMarkup('%item is not a property and a value, such as %example: @error', [
          '%item' => $item,
          '%example' => 'bundle: article',
          '@error' => $e->getMessage(),
        ]));

        return;
      }
    }
    $form_state->setValueForElement($element, $pairs);
  }

  /**
   * Adds the starting tags, the suggestions URL, and the JS to the element.
   *
   * The starting tags are the items of the text.
   *
   * @phpstan-param array<string, mixed> $element
   * @phpstan-return array<string, mixed>
   */
  public static function preRenderProps(array $element): array {
    $items = self::items(\is_string($element['#value'] ?? NULL) ? $element['#value'] : '');
    $suggestions = Url::fromRoute('graph.props_suggestions')->toString(TRUE);
    $attributes = \is_array($element['#attributes'] ?? NULL) ? $element['#attributes'] : [];
    $classes = \is_array($attributes['class'] ?? NULL) ? $attributes['class'] : [];
    $element['#attributes'] = [
      'class' => [...$classes, 'graph-props'],
      'data-graph-props' => Json::encode(\array_map(static fn (string $item): array => ['value' => $item, 'text' => $item], $items)),
      'data-graph-props-suggestions' => $suggestions->getGeneratedUrl(),
    ] + $attributes;
    BubbleableMetadata::createFromRenderArray($element)
      ->merge($suggestions)
      ->addAttachments(['library' => ['graph/props']])
      ->applyTo($element);

    return $element;
  }

  /**
   * Formats pairs as text, e.g. `bundle: article, published: true`.
   *
   * @param array<mixed> $pairs
   *   The pairs, each `['property' => 'bundle', 'value' => 'article']`. Anything else is skipped.
   */
  public static function format(array $pairs): string {
    $items = [];
    foreach ($pairs as $pair) {
      $property = \is_array($pair) ? $pair['property'] ?? NULL : NULL;
      $value = \is_array($pair) ? $pair['value'] ?? NULL : NULL;
      if (\is_string($property) && \is_scalar($value)) {
        $items[] = $property . ': ' . PresetConditions::formatValue($value);
      }
    }

    return \implode(', ', $items);
  }

  /**
   * Splits a text into items, each a pair or text that should be a pair.
   *
   * The text is split at each comma outside a quoted value. Each item is trimmed, and empty items are skipped.
   *
   * A quote starts a quoted value only at the start of the value, after the property colon. A quote inside a plain
   * value (`title: it's`) is part of the value.
   *
   * @phpstan-return list<string>
   */
  public static function items(string $text): array {
    $items = [];
    $item = '';
    $quote = NULL;
    // Whether the item has passed the colon, with only spaces since. A quoted value can start here.
    $valueStarts = FALSE;
    $colon = FALSE;
    $length = \strlen($text);
    for ($i = 0; $i < $length; $i++) {
      $char = $text[$i];
      if ($quote !== NULL) {
        if ($quote === '"' && $char === '\\' && $i + 1 < $length) {
          $item .= $char . $text[++$i];
          continue;
        }
        if ($char === $quote) {
          $quote = NULL;
        }
      }
      elseif ($char === ',') {
        $items[] = $item;
        $item = '';
        $colon = $valueStarts = FALSE;
        continue;
      }
      elseif ($valueStarts && ($char === "'" || $char === '"')) {
        $quote = $char;
        $valueStarts = FALSE;
      }
      elseif ($char === ':' && !$colon) {
        $colon = $valueStarts = TRUE;
      }
      elseif ($char !== ' ' && $char !== "\t") {
        $valueStarts = FALSE;
      }
      $item .= $char;
    }
    $items[] = $item;

    return \array_filter(\array_map(\trim(...), $items), static fn (string $item): bool => $item !== '') |> \array_values(...);
  }

  /**
   * Parses a pair from an item of the text.
   *
   * The property is before the first colon. The value is after the colon, typed as in YAML.
   *
   * @phpstan-return PairArray
   *
   * @throws \InvalidArgumentException
   *   When the item has no colon, the property is empty, or the value is not a string, number or boolean.
   */
  public static function pair(string $item): array {
    $colon = \strpos($item, ':');
    if ($colon === FALSE) {
      throw new \InvalidArgumentException('A pair is a property, a colon and a value.');
    }
    $property = \trim(\substr($item, 0, $colon));
    if ($property === '') {
      throw new \InvalidArgumentException('A pair needs a property before the colon.');
    }

    return ['property' => $property, 'value' => PresetConditions::parseValue(\trim(\substr($item, $colon + 1)))];
  }

}
