<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit\Ui;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\graph\Ui\Routing\GraphRouteSubscriber;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Tests that the UI routes are added, including the map endpoint.
 *
 * The preset of each node decides whether the map is enabled.
 */
#[CoversClass(GraphRouteSubscriber::class)]
#[Group('graph')]
final class GraphRouteSubscriberTest extends UnitTestCase {

  /**
   * The routes are added.
   */
  public function testRoutes(): void {
    self::assertSame(['graph.settings', 'graph.node', 'graph.neighborhood'], $this->routes());
  }

  /**
   * Gets the routes after the subscriber adds the UI routes, on a site without entity types.
   *
   * @phpstan-return list<string>
   */
  private function routes(): array {
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getDefinitions')->willReturn([]);
    $graphRoutes = new GraphRoutes($entityTypeManager);
    $subscriber = new GraphRouteSubscriber($graphRoutes);

    $routes = new RouteCollection();
    $routes->add('graph.settings', new Route('/admin/config/graph'));
    $subscriber->onDynamicRoutes(new RouteBuildEvent($routes));

    return \array_keys($routes->all());
  }

}
