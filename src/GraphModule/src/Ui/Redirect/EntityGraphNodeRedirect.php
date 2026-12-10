<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Redirect;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;
use Drupal\graph\Ui\Routing\GraphRoutes;

/**
 * Redirects the node of an entity to the Graph tab of the entity.
 *
 * The redirect goes to entity.<entity_type>.graph, which checks access. An entity of a type with a Graph route
 * redirects (see GraphRoutes). The route parameters come from the loaded entity (GraphRoutes::entityUrl()). The node of
 * a deleted entity keeps the graph page of the node.
 *
 * @internal
 */
final readonly class EntityGraphNodeRedirect implements GraphNodeRedirectInterface {

  public function __construct(
    private RouteProviderInterface $routes,
    private EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public function redirect(Node\NodeInterface $node): ?Url {
    if (!$node instanceof Bridge\Node\EntityNodeInterface || $node instanceof Bridge\Node\LayoutSectionNode) {
      return NULL;
    }
    $id = $node->drupalEntity;
    $entity = $this->entityTypeManager->hasDefinition($id->entityTypeId)
      ? $this->entityTypeManager->getStorage($id->entityTypeId)->load($id->id)
      : NULL;

    return match (TRUE) {
      $entity === NULL,
      $this->routes->getRoutesByNames(["entity.{$id->entityTypeId}.graph"]) === [] => NULL,
      default => GraphRoutes::entityUrl($entity),
    };
  }

}
