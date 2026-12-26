<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui\Hook;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Settings\ReachabilityTabStatus;

/**
 * Attaches the styles of the status icon of the Reachability tabs, when the settings show the status as an icon.
 *
 * @internal
 */
final readonly class TabStatus {

  /**
   * The start of the id of each Reachability tab: of a media item or a graph node, then of an entity.
   */
  private const ID_PREFIXES = ['reachability.history:', EntityTabs::ID_PREFIX];

  public function __construct(
    private ReachabilitySettings $settings,
  ) {
  }

  /**
   * Implements hook_menu_local_tasks_alter().
   *
   * @param array{tabs: array<int, array<string, array{'#attached'?: array{library?: list<string>}}>>} $data
   *   The tabs of the page, keyed by level and plugin id.
   * @param string $routeName
   *   The page route.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The cacheability of the tabs.
   */
  #[Hook('menu_local_tasks_alter')]
  public function menuLocalTasksAlter(array &$data, string $routeName, RefinableCacheableDependencyInterface &$cacheability): void {
    $cacheability->addCacheTags(['config:reachability.settings']);
    if ($this->settings->tabStatus() !== ReachabilityTabStatus::Icon) {
      return;
    }
    foreach ($data['tabs'] as $level => $tabs) {
      foreach (\array_keys($tabs) as $id) {
        if (\array_any(self::ID_PREFIXES, static fn(string $prefix): bool => \str_starts_with($id, $prefix))) {
          $data['tabs'][$level][$id]['#attached']['library'][] = 'reachability/tab-status';
        }
      }
    }
  }

}
