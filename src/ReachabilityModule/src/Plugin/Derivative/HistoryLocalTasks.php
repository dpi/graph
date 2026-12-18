<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Derivative;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Plugin\Menu\LocalTask\ReachabilityLocalTask;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Derives the Reachability tabs of a media item and graph nodes, related to the HistoryRoutes routes.
 *
 * @internal
 */
final class HistoryLocalTasks extends DeriverBase implements ContainerDeriverInterface {

  use AutowiredInstanceTrait;

  public function __construct(
    private readonly RouteProviderInterface $routeProvider,
  ) {
  }

  public static function create(ContainerInterface $container, $base_plugin_id): static {
    return static::createInstanceAutowired($container);
  }

  /**
   * @phpstan-param array<string, mixed> $base_plugin_definition
   * @phpstan-return array<string, array<string, mixed>>
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives = [];
    if ($this->routeProvider->getRoutesByNames([HistoryRoutes::MEDIA]) !== []) {
      $this->derivatives[HistoryRoutes::MEDIA] = [
        'title' => new TranslatableMarkup('Reachability'),
        'route_name' => HistoryRoutes::MEDIA,
        'class' => ReachabilityLocalTask::class,
        'base_route' => 'entity.media.canonical',
        // After 'Graph' tab of the graph module (weight 50).
        'weight' => 55,
      ] + $base_plugin_definition;
    }
    if ($this->routeProvider->getRoutesByNames([HistoryRoutes::GRAPH_NODE]) !== []) {
      $this->derivatives['graph.node'] = [
        'title' => new TranslatableMarkup('Graph'),
        'route_name' => 'graph.node',
        'base_route' => 'graph.node',
        'weight' => 0,
      ] + $base_plugin_definition;
      $this->derivatives[HistoryRoutes::GRAPH_NODE] = [
        'title' => new TranslatableMarkup('Reachability'),
        'route_name' => HistoryRoutes::GRAPH_NODE,
        'class' => ReachabilityLocalTask::class,
        'base_route' => 'graph.node',
        'weight' => 5,
      ] + $base_plugin_definition;
    }

    return $this->derivatives;
  }

}
