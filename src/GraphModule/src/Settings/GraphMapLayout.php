<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

/**
 * How the map on the Graph tab lays out the nodes.
 *
 * Each case is a layout from graphology-library (GraphMap).
 */
enum GraphMapLayout: string {

  // ForceAtlas2 with settings inferred from the graph: linked nodes stay close, and other nodes are pushed apart.
  case ForceAtlas2 = 'forceatlas2';
  // ForceAtlas2 in LinLog mode: tighter clusters, placed further apart.
  case Clusters = 'clusters';
  // One circle of nodes per kind (content, media, URLs, ...), packed together.
  case Kinds = 'kinds';
  // Every node on one circle.
  case Circle = 'circle';

}
