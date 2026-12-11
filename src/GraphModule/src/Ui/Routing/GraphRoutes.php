<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Routing;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\Entity\ConfigEntityTypeInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Controller\GraphNeighborhoodController;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\ParamConverter\PresetConverter;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Builds the UI routes.
 *
 * GraphRouteSubscriber adds the routes:
 * - graph.node: the page of a graph node.
 * - graph.neighborhood: the map endpoint.
 * - entity.<entity_type>.graph: the Graph route of every entity type in the graph. The route is on the entity page, the
 *   entity edit form, or /<entity_type>/{id}/graph.
 *
 * The tab of a config entity is on the edit form. A config entity type without an edit form has no Graph route.
 *
 * @internal
 */
final readonly class GraphRoutes {

  /**
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, for the entity types that get a Graph route.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public function routes(): RouteCollection {
    $routes = new RouteCollection();

    // The Graph tab page of any graph node, by node id, such as /admin/graph/drupal:entity:node:12. For a node with an
    // entity, the `view graph` operation on the entity decides access. For a node without an entity, the permission
    // decides.
    $routes->add('graph.node', new Route(
      path: '/admin/graph/{subject}',
      defaults: [
        '_controller' => GraphController::class,
        '_title_callback' => GraphController::class . '::nodeTitle',
        PresetConverter::PARAMETER => 'subject',
      ],
      requirements: ['_custom_access' => GraphController::class . '::access'],
      options: [
        '_admin_route' => TRUE,
        'parameters' => [
          'subject' => ['type' => GraphNodeConverter::class],
          PresetConverter::PARAMETER => ['type' => PresetConverter::class],
        ],
      ],
    ));

    // The neighborhood of a graph node, as JSON, for the map on the Graph tab: the nodes within ?hops= of the node, by
    // node id. The id is not converted by GraphNodeConverter, which redirects the node of an entity to the entity Graph
    // tab. Access needs the `view graph` and `view graph map` operations on the node entity, else the permissions. Not
    // found when the node preset disables the map.
    $routes->add('graph.neighborhood', new Route(
      path: '/admin/graph/{id}/neighborhood',
      defaults: [
        '_controller' => GraphNeighborhoodController::class,
        PresetConverter::PARAMETER => 'id',
      ],
      requirements: ['_custom_access' => GraphNeighborhoodController::class . '::access'],
      options: [
        '_admin_route' => TRUE,
        'parameters' => [PresetConverter::PARAMETER => ['type' => PresetConverter::class]],
      ],
    ));

    foreach (self::entityTypes($this->entityTypeManager) as $id => ['path' => $path, 'operation' => $operation]) {
      $routes->add("entity.{$id}.graph", new Route(
        path: $path,
        defaults: [
          '_controller' => EntityGraphController::class,
          '_title_callback' => EntityGraphController::class . '::title',
          GraphRouteEnhancer::ENTITY_TYPE => $id,
          PresetConverter::PARAMETER => $id,
        ],
        requirements: [
          ...$id === 'file' ? [] : ['_entity_access' => "{$id}.{$operation}"],
          '_custom_access' => EntityGraphController::class . '::access',
        ],
        options: [
          '_admin_route' => TRUE,
          'parameters' => [
            $id => ['type' => 'entity:' . $id],
            PresetConverter::PARAMETER => ['type' => PresetConverter::class],
          ],
        ],
      ));
    }

    return $routes;
  }

  /**
   * Gets the URL of the Graph route of an entity.
   *
   * The route parameters are those of the entity page, such as the `webform` of a webform submission.
   *
   * @internal
   */
  public static function entityUrl(EntityInterface $entity): Url {
    $type = $entity->getEntityType();
    $id = $type->id();
    $rel = match (TRUE) {
      $type instanceof ConfigEntityTypeInterface => 'edit-form',
      $type->hasLinkTemplate('canonical') => 'canonical',
      $type->hasLinkTemplate('edit-form') => 'edit-form',
      default => NULL,
    };
    $page = $rel === NULL ? NULL : $entity->toUrl($rel);
    $parameters = $page !== NULL && $page->isRouted() ? $page->getRouteParameters() : [];

    return Url::fromRoute("entity.{$id}.graph", [$id => $entity->id()] + $parameters);
  }

  /**
   * Gets the entity types with a Graph route.
   *
   * @return array<string, array{path: string, base_route: string|null, operation: string}>
   *   Keyed by entity type: the route path, the route of the page the tab goes on (NULL for no tab), and the entity
   *   operation the user needs access to.
   */
  public static function entityTypes(EntityTypeManagerInterface $entityTypeManager): array {
    $types = [];
    foreach ($entityTypeManager->getDefinitions() as $id => $type) {
      if ($type instanceof ConfigEntityTypeInterface) {
        $page = $type->getLinkTemplate('edit-form');
        if (\is_string($page)) {
          $types[$id] = ['path' => $page . '/graph', 'base_route' => "entity.{$id}.edit_form", 'operation' => 'update'];
        }
        continue;
      }
      if (!$type instanceof ContentEntityTypeInterface || \in_array($id, Bridge\Source\EntityGraphSource::INTERNAL_ENTITY_TYPES, TRUE)) {
        continue;
      }
      $types[$id] = ['path' => "/{$id}/{{$id}}/graph", 'base_route' => NULL, 'operation' => 'view'];
      foreach (['canonical' => "entity.{$id}.canonical", 'edit-form' => "entity.{$id}.edit_form"] as $template => $route) {
        $page = $type->getLinkTemplate($template);
        if (\is_string($page)) {
          $types[$id] = ['path' => $page . '/graph', 'base_route' => $route, 'operation' => 'view'];
          break;
        }
      }
    }

    return $types;
  }

}
