<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\ParamConverter\PresetConverter;
use Drupal\graph\Ui\Routing\GraphRouteEnhancer;
use Drupal\reachability\Report\Controller;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds the routes of the history of a URL.
 *
 * @internal
 */
final class HistoryRoutes extends RouteSubscriberBase {

  public const ROUTE_SUFFIX = '.history';
  public const USED_BY_SUFFIX = '.used_by';
  public const MEDIA = 'entity.media.reachability';
  public const GRAPH_NODE = 'reachability.graph_node';

  /**
   * The entity types with a Graph route but no Reachability tab of an entity.
   */
  private const EXCLUDED_ENTITY_TYPES = ['media', 'file'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public static function route(ReachabilityReport $report): string {
    return $report->route() . self::ROUTE_SUFFIX;
  }

  public static function usedByRoute(ReachabilityReport $report): string {
    return $report->route() . self::USED_BY_SUFFIX;
  }

  /**
   * Gets the route of the Reachability tab of an entity of an entity type.
   */
  public static function entityRoute(string $entityTypeId): string {
    return 'entity.' . $entityTypeId . '.reachability';
  }

  protected function alterRoutes(RouteCollection $collection): void {
    $enabled = FALSE;
    foreach (ReachabilityReport::cases() as $report) {
      $route = $collection->get($report->route());
      if ($route === NULL) {
        continue;
      }
      $enabled = TRUE;
      $collection->add(self::route($report), new Route(
        path: $route->getPath() . '/history/{hash}',
        defaults: [
          '_controller' => Controller\UrlHistoryController::class,
          '_title' => 'History',
          // The controller gets the report and the URL as objects.
          ReportRouteEnhancer::REPORT => $report->value,
        ],
        requirements: ['hash' => '[0-9a-f]{64}'] + $route->getRequirements(),
        options: $route->getOptions(),
      ));
      if ($collection->get('graph.node') !== NULL) {
        $collection->add(self::usedByRoute($report), new Route(
          path: $route->getPath() . '/used-by/{hash}',
          defaults: [
            '_controller' => Controller\UsedByController::class,
            '_title' => 'Used by',
            ReportRouteEnhancer::REPORT => $report->value,
          ],
          requirements: ['hash' => '[0-9a-f]{64}'] + $route->getRequirements(),
          options: $route->getOptions(),
        ));
      }
    }

    if ($collection->get(ReachabilityReport::Media->route()) !== NULL && $collection->get('entity.media.canonical') !== NULL) {
      $collection->add(self::MEDIA, new Route(
        path: '/media/{media}/reachability',
        defaults: [
          '_controller' => Controller\MediaHistoryController::class,
          '_title' => 'Reachability',
        ],
        requirements: [
          '_permission' => ReachabilityReport::Media->permission(),
          '_entity_access' => 'media.view',
          '_custom_access' => Controller\MediaHistoryController::class . '::access',
          'media' => '\d+',
        ],
        options: [
          '_admin_route' => TRUE,
          'parameters' => ['media' => ['type' => 'entity:media']],
        ],
      ));
    }

    if ($enabled && $collection->get('graph.node') !== NULL) {
      $collection->add(self::GRAPH_NODE, new Route(
        path: '/admin/graph/{subject}/reachability',
        defaults: [
          '_controller' => Controller\GraphNodeHistoryController::class,
          '_title' => 'Reachability',
        ],
        requirements: ['_custom_access' => Controller\GraphNodeHistoryController::class . '::access'],
        options: [
          '_admin_route' => TRUE,
          'parameters' => ['subject' => ['type' => GraphNodeConverter::class]],
        ],
      ));
    }

    if ($enabled) {
      $this->addEntityRoutes($collection);
    }
  }

  /**
   * Adds the Reachability tab of each entity type with a Graph route, at the path of the Graph route.
   *
   * The route has the parameters of the Graph route: the entity, named after the entity type, and the preset of the
   * entity. The controller gets the node of the entity too (EntityNodeConverter), as the Graph tab does.
   */
  private function addEntityRoutes(RouteCollection $collection): void {
    foreach (\array_keys($this->entityTypeManager->getDefinitions()) as $id) {
      $graph = $collection->get('entity.' . $id . '.graph');
      if ($graph === NULL || \in_array($id, self::EXCLUDED_ENTITY_TYPES, TRUE) || !\str_ends_with($graph->getPath(), '/graph')) {
        continue;
      }
      $requirements = \array_intersect_key($graph->getRequirements(), ['_entity_access' => TRUE]);
      $parameters = $graph->getOption('parameters');
      $parameters = \is_array($parameters) ? $parameters : [];
      $collection->add(self::entityRoute($id), new Route(
        path: \substr($graph->getPath(), 0, -\strlen('/graph')) . '/reachability',
        defaults: [
          '_controller' => Controller\EntityReachabilityController::class,
          '_title_callback' => Controller\EntityReachabilityController::class . '::title',
          GraphRouteEnhancer::ENTITY_TYPE => $id,
          'subject' => $id,
          PresetConverter::PARAMETER => 'subject',
        ],
        requirements: $requirements + ['_custom_access' => Controller\EntityReachabilityController::class . '::access'],
        // The entity, then the node of the entity, then the preset of the node: each is converted from the one before.
        options: [
          'parameters' => [
            $id => $parameters[$id] ?? ['type' => 'entity:' . $id],
            'subject' => ['type' => EntityNodeConverter::class],
            PresetConverter::PARAMETER => ['type' => PresetConverter::class],
          ],
        ] + $graph->getOptions(),
      ));
    }
  }

}
