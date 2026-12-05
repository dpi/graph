<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Menu\GraphLocalTask;
use Drupal\graph\Ui\Routing\GraphRoutes;

/**
 * GraphTabHooks is part of the UI. The hooks are registered only when the UI is enabled (GraphUiPass), and are outside
 * the Hook namespace that the core HookCollectorPass scans.
 *
 * @internal
 */
final class GraphTabHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly GraphSettings $settings,
  ) {
  }

  /**
   * Implements hook_entity_operation().
   *
   * @return array<string, array<string, mixed>>
   *   The Graph operation, for a user who can open the tab.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, CacheableMetadata $cacheability): array {
    $type = $entity->getEntityTypeId();
    if ($entity->isNew() || !isset(GraphRoutes::entityTypes($this->entityTypeManager)[$type])) {
      return [];
    }

    $url = Url::fromRoute("entity.{$type}.graph", [$type => $entity->id()]);
    $access = $url->access(NULL, TRUE);
    $cacheability->addCacheableDependency($access);

    return $access->isAllowed() ? ['graph' => ['title' => $this->t('Graph'), 'url' => $url, 'weight' => 50]] : [];
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * @param array<string, array<string, mixed>> $localTasks
   *   The local tasks, keyed by plugin id.
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$localTasks): void {
    $groups = [];
    foreach ($localTasks as $task) {
      if (\is_string($task['route_name'] ?? NULL) && \is_string($task['base_route'] ?? NULL)) {
        $groups[$task['route_name']] ??= $task['base_route'];
      }
    }
    foreach (GraphRoutes::entityTypes($this->entityTypeManager) as $type => ['base_route' => $base]) {
      if ($base === NULL) {
        continue;
      }
      $id = GraphLocalTask::ID_PREFIX . $type;
      $localTasks[$id] = [
        'id' => $id,
        'provider' => 'graph',
        'class' => GraphLocalTask::class,
        'route_name' => "entity.{$type}.graph",
        'route_parameters' => [],
        'base_route' => $groups[$base] ?? $base,
        'parent_id' => NULL,
        'title' => $this->t('Graph'),
        'weight' => 50,
        'options' => [],
      ];
    }
  }

  /**
   * Implements hook_menu_local_tasks_alter().
   *
   * Attaches the styles for the Graph tab counts when the module settings enable badges (GraphLocalTask).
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
    $cacheability->addCacheTags(['config:graph.settings']);
    if (!$this->settings->tabCountBadgesEnabled) {
      return;
    }
    foreach ($data['tabs'] as $level => $tabs) {
      foreach (\array_keys($tabs) as $id) {
        if (\str_starts_with($id, GraphLocalTask::ID_PREFIX)) {
          $data['tabs'][$level][$id]['#attached']['library'][] = 'graph/tab-count-badges';
        }
      }
    }
  }

  /**
   * Implements hook_entity_access().
   *
   * Fallback/mirror access for entity operations. Tab and map access should always be determined via the operation,
   * where the permission is simply an implementation detail.
   */
  #[Hook('entity_access')]
  public function entityAccess(EntityInterface $entity, string $operation, AccountInterface $account): AccessResultInterface {
    return match ($operation) {
      GraphTabAccess::TAB_OPERATION => AccessResult::allowedIfHasPermission($account, GraphTabAccess::TAB_PERMISSION),
      GraphTabAccess::MAP_OPERATION => AccessResult::allowedIfHasPermission($account, GraphTabAccess::MAP_PERMISSION),
      default => AccessResult::neutral(),
    };
  }

}
