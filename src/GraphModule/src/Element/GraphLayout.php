<?php

declare(strict_types=1);

namespace Drupal\graph\Element;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element\Textarea;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\GraphTabLayout;

/**
 * Provides a field of the Graph tab layout.
 *
 * A text area (GraphTabLayout::fromText()), shown as a drag and drop editor with JS.
 *
 * Properties:
 * - #default_value: the layout, a GraphTabLayout.
 * - #notes: (optional) a short note per block, keyed by block value.
 *
 * Once validated, the value is a GraphTabLayout.
 *
 * @code
 * $form['layout'] = [
 *   '#type' => 'graph_layout',
 *   '#title' => $this->t('Layout'),
 *   '#default_value' => GraphTabLayout::defaults(),
 * ];
 * @endcode
 *
 * @internal
 */
#[FormElement('graph_layout')]
final class GraphLayout extends Textarea {

  /**
   * @return array<string, mixed>
   *   The element defaults.
   */
  public function getInfo(): array {
    return [
      '#rows' => 4,
      '#resizable' => 'vertical',
      '#element_validate' => [[self::class, 'validateLayout']],
      '#pre_render' => [
        [self::class, 'preRenderLayout'],
        [self::class, 'preRenderGroup'],
        [self::class, 'preRenderAttachments'],
      ],
    ] + parent::getInfo();
  }

  /**
   * Gets the element value as text.
   *
   * @phpstan-param array<mixed> $element
   */
  public static function valueCallback(&$element, $input, FormStateInterface $form_state): mixed {
    if ($input === FALSE) {
      $default = $element['#default_value'] ?? NULL;

      return ($default instanceof GraphTabLayout ? $default : GraphTabLayout::defaults())->toText();
    }

    return parent::valueCallback($element, $input, $form_state);
  }

  /**
   * Converts the text to a layout for the form value.
   *
   * @phpstan-param array<mixed> $element
   * @phpstan-param array<mixed> $complete_form
   */
  public static function validateLayout(array &$element, FormStateInterface $form_state, array &$complete_form): void {
    try {
      $layout = GraphTabLayout::fromText(\is_string($element['#value'] ?? NULL) ? $element['#value'] : '');
    }
    catch (\InvalidArgumentException $e) {
      $form_state->setError($element, new TranslatableMarkup('The layout is not valid: @error', ['@error' => $e->getMessage()]));

      return;
    }
    $form_state->setValueForElement($element, $layout);
  }

  /**
   * Adds what the editor needs to the element.
   *
   * @phpstan-param array<string, mixed> $element
   * @phpstan-return array<string, mixed>
   */
  public static function preRenderLayout(array $element): array {
    $attributes = \is_array($element['#attributes'] ?? NULL) ? $element['#attributes'] : [];
    $classes = \is_array($attributes['class'] ?? NULL) ? $attributes['class'] : [];
    $blocks = [];
    foreach (GraphTabBlock::cases() as $block) {
      $blocks[$block->value] = (string) $block->label();
    }
    $notes = [];
    foreach (\is_array($element['#notes'] ?? NULL) ? $element['#notes'] : [] as $block => $note) {
      if (\is_string($note) || $note instanceof \Stringable) {
        $notes[$block] = (string) $note;
      }
    }
    $element['#attributes'] = [
      'class' => [...$classes, 'graph-layout'],
      'data-graph-layout-blocks' => Json::encode($blocks),
      'data-graph-layout-notes' => Json::encode((object) $notes),
    ] + $attributes;
    BubbleableMetadata::createFromRenderArray($element)
      ->addAttachments(['library' => ['graph/layout']])
      ->applyTo($element);

    return $element;
  }

}
