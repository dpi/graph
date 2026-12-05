<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Routing;

use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the UI routes (GraphRoutes).
 *
 * The subscriber is registered only when the UI is enabled (GraphUiPass), so with the UI disabled there are no UI
 * routes.
 *
 * @internal
 */
final readonly class GraphRouteSubscriber implements EventSubscriberInterface {

  public function __construct(
    private GraphRoutes $routes,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [RoutingEvents::DYNAMIC => 'onDynamicRoutes'];
  }

  public function onDynamicRoutes(RouteBuildEvent $event): void {
    $event->getRouteCollection()->addCollection($this->routes->routes());
  }

}
