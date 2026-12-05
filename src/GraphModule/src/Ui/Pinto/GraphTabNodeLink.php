<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows an icon that links to the graph of a listed node (graph_tab_node_link).
 *
 * The icon links to graph.node, and is used on the Graph tab and in reports.
 *
 * @internal
 */
#[Css('graph-tab-node-link.css')]
final class GraphTabNodeLink {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $url
   *   The URL of the graph of the node.
   * @param string|\Stringable $label
   *   The link text for assistive technology, also shown as the tooltip.
   */
  public function __construct(
    public readonly string $url,
    public readonly string|\Stringable $label,
  ) {
  }

}
