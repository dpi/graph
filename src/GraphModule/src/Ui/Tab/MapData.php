<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphRevisions;

/**
 * Converts a neighborhood to the nodes and edges that the Graph tab map draws.
 *
 * @internal
 *
 * @phpstan-type MapNode array{id: string, label: string, kind: string, type: string, hops: int, url: string|null, graph: string}
 * @phpstan-type MapEdge array{from: string, to: string, relation: string, field: string}
 */
final readonly class MapData {

  public function __construct(
    private GraphEntities $entities,
    private GraphFacets $facets,
  ) {
  }

  /**
   * Converts the nodes of a neighborhood.
   *
   * $state is the revision state of the map. The link to the graph page of each node keeps that state.
   *
   * @phpstan-return list<MapNode>
   */
  public function nodes(Bridge\Map\Neighborhood $neighborhood, Bridge\Revision\RevisionState $state): array {
    $nodes = [];
    foreach ($neighborhood->nodes as $node => $props) {
      $nodes[] = $this->node($node, $props, $neighborhood->hops($node), $state);
    }

    return $nodes;
  }

  /**
   * Converts the edges of a neighborhood.
   *
   * @phpstan-return list<MapEdge>
   */
  public function edges(Bridge\Map\Neighborhood $neighborhood): array {
    $edges = [];
    foreach ($neighborhood->edges as $edge => $props) {
      $edges[] = self::edge($edge, $props);
    }

    return $edges;
  }

  /**
   * Converts one node.
   *
   * The type is the label that says what the node is, the same as the Type column of the Graph tab
   * (GraphFacets::nodeLabel()). $hops is the distance from the subject of the map.
   *
   * @phpstan-return MapNode
   */
  private function node(Node\NodeInterface $node, Props\NodePropsInterface $props, int $hops, Bridge\Revision\RevisionState $state): array {
    return [
      'id' => $node->id()->value,
      'label' => $this->entities->text($node, $props),
      'kind' => $this->entities->kind($node, $props),
      'type' => $this->facets->nodeLabel($props),
      'hops' => $hops,
      'url' => $this->entities->url($node, $props)?->toString(),
      'graph' => self::graphUrl($node, $state),
    ];
  }

  /**
   * Gets the URL of the graph page of a node (graph.node).
   *
   * The URL has the revision state in the query, unless the state is the default revision.
   */
  private static function graphUrl(Node\NodeInterface $node, Bridge\Revision\RevisionState $state): string {
    $query = $state === Bridge\Revision\RevisionState::Default ? [] : [GraphRevisions::QUERY => $state->value];

    return Url::fromRoute('graph.node', ['subject' => $node->id()->value], $query === [] ? [] : ['query' => $query])->toString();
  }

  /**
   * Converts one edge. The relations and the fields of the edge are comma separated.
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

}
