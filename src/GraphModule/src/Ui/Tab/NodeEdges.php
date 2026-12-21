<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Props;

/**
 * Stores the edges of a node in one direction, as stored in the graph.
 *
 * The direction is out of the node or into the node. Each edge is the id of the node at the other end and the edge
 * props, without the reserved `from` and `to`. The list has at most $limit edges. The list is capped when the graph
 * has more edges in the direction.
 *
 * @phpstan-type NodeEdge array{node: \Dpi\Graph\Id\NodeId, props: array<string, scalar|list<scalar>>}
 *
 * @internal
 */
final readonly class NodeEdges {

  /**
   * @phpstan-param list<NodeEdge> $edges
   * @phpstan-param positive-int $limit
   */
  private function __construct(
    public array $edges,
    public bool $capped,
    public int $limit,
  ) {
  }

  /**
   * Makes the list of the edges out of a node.
   *
   * The list keeps the first $limit edges. To learn whether there are more edges, read $limit + 1 edges.
   *
   * @phpstan-param iterable<\Dpi\Graph\Edge\Edge, \Dpi\Graph\Props\EdgePropsInterface> $edges
   * @phpstan-param positive-int $limit
   */
  public static function out(iterable $edges, int $limit): self {
    return self::first($edges, $limit, out: TRUE);
  }

  /**
   * Makes the list of the edges into a node.
   *
   * The list keeps the first $limit edges. To learn whether there are more edges, read $limit + 1 edges.
   *
   * @phpstan-param iterable<\Dpi\Graph\Edge\Edge, \Dpi\Graph\Props\EdgePropsInterface> $edges
   * @phpstan-param positive-int $limit
   */
  public static function in(iterable $edges, int $limit): self {
    return self::first($edges, $limit, out: FALSE);
  }

  /**
   * Keeps the first $limit edges of one direction.
   *
   * The node at the other end is the end node of an edge out of the node, and the start node of an edge into the node.
   *
   * @phpstan-param iterable<\Dpi\Graph\Edge\Edge, \Dpi\Graph\Props\EdgePropsInterface> $edges
   * @phpstan-param positive-int $limit
   */
  private static function first(iterable $edges, int $limit, bool $out): self {
    $kept = [];
    $capped = FALSE;
    foreach ($edges as $edge => $props) {
      if (\count($kept) === $limit) {
        $capped = TRUE;
        break;
      }
      $kept[] = [
        'node' => ($out ? $edge->to : $edge->from)->id(),
        'props' => \array_diff_key($props->toArray(), \array_flip(Props\EdgeProps::RESERVED)),
      ];
    }

    return new self(
      edges: $kept,
      capped: $capped,
      limit: $limit,
    );
  }

}
