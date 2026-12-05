<?php

declare(strict_types=1);

namespace Drupal\graph\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides the help on the module admin pages, currently the Presets page.
 *
 * @internal
 */
final class GraphHelp {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $routeName, RouteMatchInterface $routeMatch): ?string {
    return match ($routeName) {
      'entity.graph_preset.collection' => $this->presets(),
      default => NULL,
    };
  }

  /**
   * Gets the help of the Presets page, which explains which preset a page uses.
   */
  private function presets(): string {
    return '<p>' . $this->t('The first enabled preset in the list is used. Drag a row to change the order.') . '</p>';
  }

}
