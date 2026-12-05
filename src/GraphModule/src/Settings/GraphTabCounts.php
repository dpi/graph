<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

/**
 * Which counts the label of the Graph tab on an entity shows (GraphLocalTask).
 *
 * The label shows one of:
 * - no counts: "Graph".
 * - both counts, Used by then Uses: "Graph (2, 5)".
 * - one of the two counts: "Graph (2)".
 * - the total of both counts: "Graph (7)".
 */
enum GraphTabCounts: string {

  case None = 'none';
  case Both = 'both';
  case UsedBy = 'used-by';
  case Uses = 'uses';
  case Total = 'total';

}
