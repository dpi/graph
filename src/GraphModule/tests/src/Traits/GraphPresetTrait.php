<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Dpi\Graph\Node;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\graph\Entity\GraphPreset;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\Preset;

/**
 * Sets the Graph tab settings for a test, on the `default` preset.
 *
 * The settings are saved the same way the preset form saves them.
 */
trait GraphPresetTrait {

  /**
   * Sets values of the `default` preset, by config key such as `uses-reach`, and saves the preset.
   *
   * @param array<string, mixed> $values
   *   The values, keyed by config key.
   */
  protected function setPreset(array $values): void {
    $preset = $this->preset();
    foreach ($values as $key => $value) {
      $preset->set($key, $value);
    }
    $preset->save();
  }

  /**
   * Loads the `default` preset, as saved.
   */
  protected function preset(): GraphPreset {
    $preset = GraphPreset::load('default');
    self::assertInstanceOf(GraphPreset::class, $preset);

    return $preset;
  }

  /**
   * Gets the edit form of the `default` preset, for the form builder to build or submit.
   */
  protected function presetForm(): EntityFormInterface {
    return $this->container->get('entity_type.manager')->getFormObject('graph_preset', 'edit')->setEntity($this->preset());
  }

  /**
   * Gets the Graph tab settings for a node, the same as the pages of the node.
   */
  protected function presetFor(Node\NodeInterface $node): Preset {
    return $this->container->get(GraphPresets::class)->for($node);
  }

}
