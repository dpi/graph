<?php

declare(strict_types=1);

namespace Drupal\graph\Routing;

use Drupal\Core\Routing\EnhancerInterface;
use Drupal\graph\Settings\GraphConnections;
use Symfony\Component\HttpFoundation\Request;

/**
 * Passes the connection of a route to the controller as a GraphConnection.
 *
 * A route of a connection has the connection name in a path parameter. The PARAMETER default has the name of that
 * parameter, such as `connection`. The parameter becomes the connection with that name.
 *
 * The parameter is removed when the site has no connection with the name. A route enhancer runs before the access
 * check of the route. So the controller, which runs after the access check, answers that an unknown connection is not
 * found. A user without the permission of the route gets the same answer for every name.
 *
 * @internal
 */
final readonly class GraphConnectionEnhancer implements EnhancerInterface {

  /**
   * The route default with the name of the path parameter of the connection name.
   */
  public const PARAMETER = '_graph_connection';

  public function __construct(
    private GraphConnections $connections,
  ) {
  }

  /**
   * Replaces the connection name in the route defaults of a route with the PARAMETER default.
   *
   * @phpstan-param array<string, mixed> $defaults
   * @phpstan-return array<string, mixed>
   */
  public function enhance(array $defaults, Request $request): array {
    $parameter = $defaults[self::PARAMETER] ?? NULL;
    if (!\is_string($parameter)) {
      return $defaults;
    }

    $name = $defaults[$parameter] ?? NULL;
    $connection = \is_string($name) ? $this->connections->get($name) : NULL;
    if ($connection === NULL) {
      unset($defaults[$parameter]);
    }
    else {
      $defaults[$parameter] = $connection;
    }

    return $defaults;
  }

}
