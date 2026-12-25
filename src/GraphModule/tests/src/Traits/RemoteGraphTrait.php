<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Dpi\Graph\Source;

/**
 * Reads the remote nodes and the edges of the graph of a test, as plain data.
 *
 * The test class also uses GraphStoreTrait.
 */
trait RemoteGraphTrait {

  /**
   * @return array<string, array<string, mixed>>
   *   The props of the remote nodes, keyed by id, sorted by id, as read back.
   */
  private function remoteNodes(): array {
    $nodes = [];
    foreach ($this->graph->nodes() as $node => $props) {
      if ($node instanceof Source\Remote\RemoteNode) {
        $nodes[$node->id()->value] = self::withoutOrigins($props->toArray());
        \ksort($nodes[$node->id()->value]);
      }
    }
    \ksort($nodes);

    return $nodes;
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The edge props, keyed by "from > to".
   */
  private function edges(): array {
    $edges = [];
    foreach ($this->graph->edges() as $edge => $edgeProps) {
      [$from, $to, $props] = [$edge->from->id(), $edge->to->id(), $edgeProps->toArray()];
      \ksort($props);
      $edges["{$from} > {$to}"] = self::withoutOrigins($props);
    }

    return $edges;
  }

}
