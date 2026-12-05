<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Redirect;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;

/**
 * Redirects the node of an entity to the Graph tab of the entity.
 *
 * The redirect goes to entity.<entity_type>.graph, which checks access. Content entities redirect, and config entities
 * of a type with a tab (an edit form, see GraphRoutes).
 *
 * @internal
 */
final readonly class EntityGraphNodeRedirect implements GraphNodeRedirectInterface {

  public function __construct(
    private RouteProviderInterface $routes,
  ) {
  }

  public function redirect(Node\NodeInterface $node): ?Url {
    if (!$node instanceof Bridge\Node\EntityNodeInterface || $node instanceof Bridge\Node\LayoutSectionNode) {
      return NULL;
    }
    $route = "entity.{$node->drupalEntity->entityTypeId}.graph";
    if ($node instanceof Bridge\Node\DrupalConfigEntityNode && $this->routes->getRoutesByNames([$route]) === []) {
      return NULL;
    }

    return Url::fromRoute($route, [$node->drupalEntity->entityTypeId => $node->drupalEntity->id]);
  }

}
