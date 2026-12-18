<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\reachability\Report\Controller;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds the routes of the history of a URL.
 *
 * - The History page of a URL of each enabled report, under the report page.
 * - The Reachability tab of a media entity.
 * - The Reachability tab of a graph node.
 *
 * @internal
 */
final class HistoryRoutes extends RouteSubscriberBase {

  public const ROUTE_SUFFIX = '.history';
  public const MEDIA = 'entity.media.reachability';
  public const GRAPH_NODE = 'reachability.graph_node';

  public static function route(ReachabilityReport $report): string {
    return $report->route() . self::ROUTE_SUFFIX;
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
          'report' => $report->value,
        ],
        requirements: ['hash' => '[0-9a-f]{64}'] + $route->getRequirements(),
        options: $route->getOptions(),
      ));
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
  }

}
