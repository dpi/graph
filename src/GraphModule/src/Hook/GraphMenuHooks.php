<?php

declare(strict_types=1);

namespace Drupal\graph\Hook;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\system\MenuInterface;

/**
 * Removes a deleted menu from the menus that the menu source reads.
 *
 * @internal
 */
final readonly class GraphMenuHooks {

  public function __construct(
    private GraphSourceSettings $sourceSettings,
    private EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for menus.
   *
   * The menu is removed from the default menus, and from the menus of each customised graph. A customised graph stays
   * customised when the deleted menu was the only menu of the graph, so the graph then reads no menus.
   *
   * Nothing is removed while config is imported, because the import brings the menu settings of the other site.
   */
  #[Hook('menu_delete')]
  public function menuDelete(MenuInterface $menu): void {
    if ($menu->isSyncing()) {
      return;
    }
    $id = (string) $menu->id();

    $default = $this->sourceSettings->default(Bridge\Source\MenuGraphSource::class);
    if (\in_array($id, $default->menus, TRUE)) {
      $this->sourceSettings->setDefault(Bridge\Source\MenuGraphSource::class, self::without($default, $id));
    }

    foreach ($this->entityTypeManager->getStorage('graph')->loadMultiple() as $graph) {
      $menus = $graph instanceof Graph ? $this->sourceSettings->of($graph, Bridge\Source\MenuGraphSource::class) : NULL;
      if ($graph instanceof Graph && $menus !== NULL && \in_array($id, $menus->menus, TRUE)) {
        $this->sourceSettings->set($graph, Bridge\Source\MenuGraphSource::class, self::without($menus, $id))->save();
      }
    }
  }

  /**
   * Makes menu settings without a menu.
   */
  private static function without(Bridge\Source\MenuSettings $settings, string $id): Bridge\Source\MenuSettings {
    return new Bridge\Source\MenuSettings(menus: \array_diff($settings->menus, [$id]));
  }

}
