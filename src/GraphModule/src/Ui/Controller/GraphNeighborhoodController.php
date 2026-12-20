<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Controller;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Traversal;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphProfiling;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\Tab\MapData;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Component\Stopwatch\StopwatchEvent;

/**
 * Returns the neighborhood of a node as JSON, for the Graph tab map.
 *
 * @internal
 */
final class GraphNeighborhoodController implements ContainerInjectionInterface {

  public function __construct(
    private readonly GraphStoreInterface $graph,
    private readonly GraphEntities $entities,
    private readonly GraphSettings $settings,
    private readonly MapData $mapData,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Checks access to the graph of the node and the map around the node.
   *
   * For a node with an entity, the user needs the GraphTabAccess::TAB_OPERATION and GraphTabAccess::MAP_OPERATION
   * operations on the entity. For a node without an entity, the user needs the permissions.
   */
  public function access(string $id): AccessResultInterface {
    $node = $this->load($id);

    return AccessResult::allowedIf(
      condition: $node !== NULL &&
        $this->entities->graphViewable($node->node) &&
        $this->entities->mapViewable($node->node),
    )->setCacheMaxAge(0);
  }

  /**
   * Returns the neighborhood as JSON.
   *
   * The neighborhood has the nodes within $hops edges of the node. $uses follows the edges to the nodes that the node
   * uses, and $usedBy follows the edges from the nodes that use the node. Not found when the layout of the node preset
   * has no map, or the node is not in the graph.
   */
  public function __invoke(
    string $id,
    Preset $preset,
    #[MapQueryParameter] int $hops = 1,
    #[MapQueryParameter] bool $uses = TRUE,
    #[MapQueryParameter(name: 'used_by')] bool $usedBy = TRUE,
    Bridge\Revision\RevisionState $state = Bridge\Revision\RevisionState::Default,
  ): JsonResponse {
    if (!$preset->mapEnabled()) {
      throw new NotFoundHttpException();
    }
    $timer = $this->timer();
    $subject = $this->load($id) ?? throw new NotFoundHttpException();
    $hops = \clamp($hops, 1, GraphSettings::NEIGHBORHOOD_MAX_HOPS);

    $neighborhood = $this->search($preset, $state)->around($subject, $hops, ...self::directions($uses, $usedBy));
    $nodes = $this->mapData->nodes($neighborhood, $state);
    $edges = $this->mapData->edges($neighborhood);

    return self::privateJson([
      'hops' => $hops,
      'truncated' => $neighborhood->truncated,
      // The time from the request to the response, the same as the section totals. NULL when profiling is disabled.
      'took' => $timer === NULL ? NULL : \round($timer->stop()->getDuration(), 2),
      'connection' => $this->graph instanceof AdapterGraphStore ? $this->graph->connection : NULL,
      'nodes' => $nodes,
      'edges' => $edges,
    ]);
  }

  /**
   * Starts the timer of the response, or returns NULL when profiling is disabled.
   */
  private function timer(): ?StopwatchEvent {
    if ($this->settings->profiling === GraphProfiling::Off) {
      return NULL;
    }

    return (new Stopwatch(TRUE))->start('neighborhood');
  }

  /**
   * Creates the search, with the carriers of the preset and the edges of the revision state.
   *
   * The search skips the nodes that the user cannot view, and stops at GraphSettings::NEIGHBORHOOD_MAX_NODES nodes.
   */
  private function search(Preset $preset, Bridge\Revision\RevisionState $state): Bridge\Map\NeighborhoodSearch {
    return new Bridge\Map\NeighborhoodSearch(
      graph: $this->graph,
      visibility: $this->entities,
      usesCarriers: $preset->usesCarriers,
      usedByCarriers: $preset->usedByCarriers,
      maxNodes: GraphSettings::NEIGHBORHOOD_MAX_NODES,
      perspective: Bridge\Revision\Perspective::of($state),
    );
  }

  /**
   * Gets the directions to follow: out for Uses, and in for Used by.
   *
   * @phpstan-return list<\Dpi\Graph\Traversal\Direction>
   */
  private static function directions(bool $uses, bool $usedBy): array {
    return [
      ...($uses ? [Traversal\Direction::Out] : []),
      ...($usedBy ? [Traversal\Direction::In] : []),
    ];
  }

  /**
   * Creates a JSON response that is not cached.
   *
   * The graph changes without invalidating any cache tag, so the response is private.
   *
   * @phpstan-param array<string, mixed> $data
   */
  private static function privateJson(array $data): JsonResponse {
    $response = new JsonResponse($data);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');

    return $response;
  }

  /**
   * Loads the node, or returns NULL when the id is not a node id or the node is not in the graph.
   */
  private function load(string $id): ?Node\NodeWithProps {
    try {
      return $this->graph->loadNode(Id\NodeId::of($id));
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

}
