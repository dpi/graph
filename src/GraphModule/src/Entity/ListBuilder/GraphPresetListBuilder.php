<?php

declare(strict_types=1);

namespace Drupal\graph\Entity\ListBuilder;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\DraggableListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Shows the Presets page.
 *
 * The page has a row per Graph tab preset, sorted by weight. Dragging a row changes the weight. Each row has the preset
 * operations, including Duplicate.
 *
 * @internal
 */
final class GraphPresetListBuilder extends DraggableListBuilder {

  public function getFormId(): string {
    return 'graph_preset_list';
  }

  /**
   * @return array<string, mixed>
   *   The header cells.
   */
  public function buildHeader(): array {
    return ['label' => $this->t('Preset')] + parent::buildHeader();
  }

  /**
   * @return array<string, mixed>
   *   The row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    return ['label' => $entity->label()] + parent::buildRow($entity);
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The operations, with Duplicate after Edit.
   */
  protected function getDefaultOperations(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $cacheability ??= new CacheableMetadata();
    $operations = parent::getDefaultOperations($entity, $cacheability);
    $access = $entity->access('duplicate', return_as_object: TRUE);
    $cacheability->addCacheableDependency($access);
    if ($access->isAllowed() && $entity->hasLinkTemplate('duplicate-form')) {
      $operations['duplicate'] = [
        'title' => $this->t('Duplicate'),
        'weight' => 15,
        'url' => $this->ensureDestination($entity->toUrl('duplicate-form')),
      ];
    }

    return $operations;
  }

}
