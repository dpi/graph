<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Menu;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds the Edit preset action (PresetLocalAction) to each page with a preset.
 *
 * The pages are the page of a graph node (graph.node), and the Graph tab of each entity type
 * (entity.<entity_type>.graph, GraphRoutes).
 *
 * @internal
 */
final class PresetLocalActionDeriver extends DeriverBase implements ContainerDeriverInterface {

  use AutowiredInstanceTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * @phpstan-param string $base_plugin_id
   */
  public static function create(ContainerInterface $container, $base_plugin_id): static {
    return static::createInstanceAutowired($container);
  }

  /**
   * @phpstan-param array<string, mixed> $base_plugin_definition
   *
   * @return array<string, array<string, mixed>>
   *   One action, shown on each page with a preset.
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives['edit'] = [
      'appears_on' => [
        'graph.node',
        ...\array_map(static fn (string $id): string => "entity.{$id}.graph", \array_keys(GraphRoutes::entityTypes($this->entityTypeManager))),
      ],
    ] + $base_plugin_definition;

    return $this->derivatives;
  }

}
