<?php

declare(strict_types=1);

namespace Drupal\graph\Ui;

/**
 * Defines who can view the Graph tab and the map of an entity.
 *
 * Access is defined as entity operations, and the permissions that allow each operation
 * (GraphTabHooks::entityAccess()). Another module can change the result, as for any entity operation.
 *
 * GraphTabAccess is part of the UI. The service is registered only when the UI is enabled (GraphUiPass), so the
 * permissions are only defined then (GraphPermissions).
 *
 * @internal
 */
final class GraphTabAccess {

  /**
   * The entity operation for viewing the Graph tab of an entity, and the page of the entity node (graph.node).
   */
  public const TAB_OPERATION = 'view graph';

  /**
   * The permission that allows TAB_OPERATION.
   *
   * The permission also allows viewing the graph page of a node without an entity, such as a URL or a file on disk.
   */
  public const TAB_PERMISSION = 'view entity graph';

  /**
   * The entity operation for viewing the map around an entity, on the map page and on the Graph tab.
   */
  public const MAP_OPERATION = 'view graph map';

  /**
   * The permission that allows MAP_OPERATION.
   *
   * The permission also allows viewing the map around a node without an entity, such as a URL or a file on disk.
   */
  public const MAP_PERMISSION = 'view graph map';

  /**
   * Gets the permissions for the Graph tab and the map, in the format of a module permissions.yml.
   *
   * @return array<string, array{title: string, description: string, 'restrict access': bool}>
   *   The permissions, keyed by name.
   */
  public function permissions(): array {
    $exposes = 'The graph may expose information about data on or outside of the site the user may not have direct access to.';

    return [
      self::TAB_PERMISSION => [
        'title' => "View an entity's graph",
        'description' => 'The Graph tab of an entity the user can view: what uses it and what it uses, listing only what the user can also view. Allows the view graph operation of every entity. ' . $exposes,
        'restrict access' => TRUE,
      ],
      self::MAP_PERMISSION => [
        'title' => 'View the graph map',
        'description' => "The map at the top of the Graph tab, with View an entity's graph: the nodes around the entity, a few hops out, and around any node clicked. Allows the view graph map operation of every entity. " . $exposes,
        'restrict access' => TRUE,
      ],
    ];
  }

}
