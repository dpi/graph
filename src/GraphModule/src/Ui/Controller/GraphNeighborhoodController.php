<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Controller;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphProfiling;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\Preset;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Stopwatch\Stopwatch;

/**
 * Returns the neighborhood of a node as JSON, for the Graph tab map.
 *
 * The route is graph.neighborhood. The neighborhood is every node within `?hops=` edges of the node, and the edges
 * between those nodes (NeighborhoodSearch). The search uses the carriers of the node preset, and returns only the nodes
 * the user can view.
 *
 * @internal
 *
 * @phpstan-type MapNode array{id: string, label: string, kind: string, type: string, hops: int, url: string|null, graph: string}
 * @phpstan-type MapEdge array{from: string, to: string, relation: string, field: string}
 */
final class GraphNeighborhoodController implements ContainerInjectionInterface {

  public function __construct(
    private readonly GraphStoreInterface $graph,
    private readonly GraphEntities $entities,
    private readonly GraphFacets $facets,
    private readonly GraphSettings $settings,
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
   * Not found when the layout of the node preset has no map.
   */
  public function __invoke(
    string $id,
    Preset $preset,
    #[MapQueryParameter] int $hops = 1,
    #[MapQueryParameter] bool $uses = TRUE,
    #[MapQueryParameter(name: 'used_by')] bool $usedBy = TRUE,
  ): JsonResponse {
    if (!$preset->mapEnabled()) {
      throw new NotFoundHttpException();
    }
    $event = $this->settings->profiling !== GraphProfiling::Off
      ? (new Stopwatch(TRUE))->start('neighborhood')
      : NULL;
    $subject = $this->load($id) ?? throw new NotFoundHttpException();
    $hops = \clamp($hops, 1, GraphSettings::NEIGHBORHOOD_MAX_HOPS);
    $directions = [
      ...($uses ? [Traversal\Direction::Out] : []),
      ...($usedBy ? [Traversal\Direction::In] : []),
    ];

    $search = new Bridge\Map\NeighborhoodSearch(
      graph: $this->graph,
      visibility: $this->entities,
      usesCarriers: $preset->usesCarriers,
      usedByCarriers: $preset->usedByCarriers,
      maxNodes: GraphSettings::NEIGHBORHOOD_MAX_NODES,
    );
    $neighborhood = $search->around($subject, $hops, ...$directions);

    $nodes = [];
    foreach ($neighborhood->nodes as $node => $props) {
      $nodes[] = $this->node($node, $props, $neighborhood);
    }
    $edges = [];
    foreach ($neighborhood->edges as $edge => $props) {
      $edges[] = self::edge($edge, $props);
    }

    $response = new JsonResponse([
      'hops' => $hops,
      'truncated' => $neighborhood->truncated,
      // The time from the request to the response, the same as the section totals. NULL when profiling is disabled.
      'took' => $event === NULL ? NULL : \round($event->stop()->getDuration(), 2),
      'connection' => $this->graph instanceof AdapterGraphStore ? $this->graph->connection : NULL,
      'nodes' => $nodes,
      'edges' => $edges,
    ]);
    // The graph changes without invalidating any cache tag, so the response is private.
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');

    return $response;
  }

  /**
   * Converts a neighborhood node to the format the map draws.
   *
   * @phpstan-return MapNode
   */
  private function node(Node\NodeInterface $node, Props\NodePropsInterface $props, Bridge\Map\Neighborhood $neighborhood): array {
    return [
      'id' => $node->id()->value,
      'label' => $this->entities->text($node, $props),
      'kind' => $this->entities->kind($node, $props),
      'type' => $this->typeLabel($props),
      'hops' => $neighborhood->hops($node),
      'url' => $this->entities->url($node, $props)?->toString(),
      'graph' => Url::fromRoute('graph.node', ['subject' => $node->id()->value])->toString(),
    ];
  }

  /**
   * Converts a neighborhood edge to the format the map draws.
   *
   * @phpstan-return MapEdge
   */
  private static function edge(Edge\Edge $edge, Props\EdgePropsInterface $props): array {
    $props = Bridge\Source\Edge\ReferenceEdgeProps::of($props);

    return [
      'from' => $edge->from->id()->value,
      'to' => $edge->to->id()->value,
      'relation' => \implode(',', $props->relations),
      'field' => \implode(',', $props->fields),
    ];
  }

  /**
   * Gets the label that says what a node is, the same as the Type column (GraphFacets::nodeLabel()).
   */
  private function typeLabel(Props\NodePropsInterface $props): string {
    return $this->facets->nodeLabel($props);
  }

  private function load(string $id): ?Node\NodeWithProps {
    try {
      return $this->graph->loadNode(Id\NodeId::of($id));
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

}
