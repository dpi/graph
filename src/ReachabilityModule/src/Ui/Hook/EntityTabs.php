<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\reachability\Plugin\Menu\LocalTask\ReachabilityLocalTask;
use Drupal\reachability\Report\Controller\EntityReachabilityController;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Route;

/**
 * Adds the Reachability tab and operation of an entity beside the Graph tab and operation, where the tab has a route.
 *
 * @internal
 */
final readonly class EntityTabs {

  /**
   * The start of the id of each tab. The entity type of the tab follows.
   */
  public const ID_PREFIX = 'reachability.entity:';

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private RouteProviderInterface $routeProvider,
  ) {
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * Each tab is on the page of the Graph tab, in the group of the tabs of the page, as the Graph tab is.
   *
   * @param array<string, array<string, mixed>> $localTasks
   *   The local tasks, keyed by plugin id.
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$localTasks): void {
    // The page of the Graph tab of each entity type with a Reachability tab, keyed by the route of the tab.
    $bases = [];
    foreach (GraphRoutes::entityTypes($this->entityTypeManager) as $type => ['base_route' => $base]) {
      if ($base !== NULL) {
        $bases[HistoryRoutes::entityRoute((string) $type)] = $base;
      }
    }
    $groups = [];
    foreach ($localTasks as $task) {
      if (\is_string($task['route_name'] ?? NULL) && \is_string($task['base_route'] ?? NULL)) {
        $groups[$task['route_name']] ??= $task['base_route'];
      }
    }
    foreach ($bases as $name => $base) {
      // The Reachability tab of a media item has the route name of an entity tab, but is not one.
      if ($this->route($name)?->getDefault('_controller') !== EntityReachabilityController::class) {
        continue;
      }
      $id = self::ID_PREFIX . \substr($name, \strlen('entity.'), -\strlen('.reachability'));
      $localTasks[$id] = [
        'id' => $id,
        'provider' => 'reachability',
        'class' => ReachabilityLocalTask::class,
        'route_name' => $name,
        'route_parameters' => [],
        'base_route' => $groups[$base] ?? $base,
        'parent_id' => NULL,
        'title' => new TranslatableMarkup('Reachability'),
        // After the Graph tab (weight 50).
        'weight' => 55,
        'options' => [],
      ];
    }
  }

  /**
   * Implements hook_entity_operation().
   *
   * @phpstan-return array<string, array<string, mixed>>
   *   The Reachability operation, for a user who can open the tab.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, CacheableMetadata $cacheability): array {
    $route = HistoryRoutes::entityRoute($entity->getEntityTypeId());
    if ($entity->isNew() || $this->route($route)?->getDefault('_controller') !== EntityReachabilityController::class) {
      return [];
    }

    // The route has the parameters of the Graph route of the entity, such as the `webform` of a webform submission.
    $url = Url::fromRoute($route, GraphRoutes::entityUrl($entity)->getRouteParameters());
    $access = $url->access(NULL, TRUE);
    $cacheability->addCacheableDependency($access);

    // After the Graph operation of the graph module (weight 50), as the tabs.
    return $access->isAllowed() ? ['reachability' => ['title' => new TranslatableMarkup('Reachability'), 'url' => $url, 'weight' => 55]] : [];
  }

  /**
   * Gets a route, or NULL when there is no route of the name.
   */
  private function route(string $name): ?Route {
    try {
      return $this->routeProvider->getRouteByName($name);
    }
    catch (RouteNotFoundException) {
      return NULL;
    }
  }

}
