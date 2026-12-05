<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Routing;

use Drupal\Core\Routing\EnhancerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Passes the entity of a Graph route to the controller as `$entity`.
 *
 * The route parameter is named after the entity type (`{node}`, `{media}`), the same as on the page the tab belongs to.
 * Controller arguments are matched by name, so the entity is copied to `entity`.
 *
 * The enhancer runs after the entity is upcast (ParamConversionEnhancer), so `entity` is the loaded entity.
 *
 * @internal
 */
final class GraphRouteEnhancer implements EnhancerInterface {

  /**
   * The route default with the name of the parameter that stores the entity, which is the entity type.
   */
  public const ENTITY_TYPE = '_graph_entity_type';

  /**
   * Copies the entity to `entity` in the route defaults.
   *
   * $defaults contains the route defaults, with the parameters upcast.
   *
   * @phpstan-param array<string, mixed> $defaults
   * @phpstan-return array<string, mixed>
   */
  public function enhance(array $defaults, Request $request): array {
    $type = $defaults[self::ENTITY_TYPE] ?? NULL;
    if (\is_string($type) && isset($defaults[$type])) {
      $defaults['entity'] = $defaults[$type];
    }

    return $defaults;
  }

}
