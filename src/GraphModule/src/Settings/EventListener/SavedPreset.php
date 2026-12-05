<?php

declare(strict_types=1);

namespace Drupal\graph\Settings\EventListener;

use Drupal\graph\Entity\GraphPreset;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Settings\PresetConditions;

/**
 * Stores an enabled preset saved on the Presets page.
 *
 * The preset contains the preset edit form (Preset::$editUrl). The weight and
 * conditions are used when the preset is collected (CollectPresetsEvent).
 *
 * @internal
 */
final readonly class SavedPreset {

  private function __construct(
    public Preset $preset,
    public int $weight,
    public PresetConditions $conditions,
  ) {
  }

  /**
   * Converts a saved preset to the settings, weight and conditions.
   */
  public static function fromEntity(GraphPreset $entity): self {
    return new self(
      preset: Preset::fromEntity($entity)->withEditUrl($entity->toUrl('edit-form')),
      weight: $entity->getWeight(),
      conditions: PresetConditions::fromConfig($entity->get('conditions')),
    );
  }

}
