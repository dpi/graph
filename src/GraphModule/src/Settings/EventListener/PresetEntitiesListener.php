<?php

declare(strict_types=1);

namespace Drupal\graph\Settings\EventListener;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\GraphPreset;
use Drupal\graph\Settings\Event\CollectPresetsEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the presets saved on the Presets page to the presets of a node.
 *
 * Each enabled GraphPreset whose conditions match the node props (PresetConditions) is added to CollectPresetsEvent,
 * with the preset weight and the preset edit form. A preset without conditions applies to every node. The node props
 * are loaded only for a preset with conditions.
 *
 * Each GraphPreset is converted to a Preset the first time presets are collected, and kept. Saving or deleting a preset
 * clears the converted presets, so a change saved during the request is seen.
 *
 * @internal
 */
final class PresetEntitiesListener implements EventSubscriberInterface {

  /**
   * The converted enabled presets. NULL until converted.
   *
   * @var list<\Drupal\graph\Settings\EventListener\SavedPreset>|null
   */
  private ?array $presets = NULL;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [
      CollectPresetsEvent::class => 'collect',
      ConfigEvents::SAVE => 'onChange',
      ConfigEvents::DELETE => 'onChange',
    ];
  }

  /**
   * Adds each enabled preset with conditions that match the node.
   *
   * Each preset is added with the preset weight and the preset edit form.
   */
  public function collect(CollectPresetsEvent $event): void {
    foreach ($this->presets() as $saved) {
      if ($saved->conditions->isEmpty() || $saved->conditions->matches($event->props())) {
        $event->add($saved->preset, $saved->weight, $saved->preset->editUrl);
      }
    }
  }

  /**
   * Clears the converted presets when a preset is saved or deleted.
   */
  public function onChange(ConfigCrudEvent $event): void {
    if (\str_starts_with($event->getConfig()->getName(), 'graph.preset.')) {
      $this->presets = NULL;
    }
  }

  /**
   * Gets the converted enabled presets.
   *
   * @phpstan-return iterable<\Drupal\graph\Settings\EventListener\SavedPreset>
   */
  private function presets(): iterable {
    if ($this->presets === NULL) {
      $this->presets = [];
      foreach ($this->entityTypeManager->getStorage('graph_preset')->loadMultiple() as $entity) {
        if ($entity instanceof GraphPreset && $entity->status()) {
          $this->presets[] = SavedPreset::fromEntity($entity);
        }
      }
    }

    return $this->presets;
  }

}
