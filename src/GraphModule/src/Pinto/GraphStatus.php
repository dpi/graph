<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\Core\Template\Attribute;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows the graphs table on the Status page (graph_status).
 *
 * Every few seconds, the table pings the store of each graph again (htmx) and replaces itself with the response. The
 * pulse of each indicator keeps time with the clock, so a refresh does not restart it. The table columns have fixed
 * widths, so a refresh never moves them.
 *
 * @internal
 */
#[Css('graph-status.css')]
final class GraphStatus {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $id
   *   The table id, which each refresh selects and replaces.
   * @param array<string, mixed> $content
   *   The graphs table, as a render array.
   * @param \Drupal\Core\Template\Attribute $attributes
   *   The other table attributes, including the request that refreshes the table.
   */
  public function __construct(
    public readonly string $id,
    public readonly array $content,
    public readonly Attribute $attributes,
  ) {
  }

}
