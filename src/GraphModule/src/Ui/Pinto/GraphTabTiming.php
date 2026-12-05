<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows the time of a query on the Graph tab (graph_tab_timing).
 *
 * The query is shown as the title.
 *
 * @internal
 */
final class GraphTabTiming {

  use DrupalInvokableSlotsTrait;

  /**
   * Sets the time and the query.
   *
   * $time contains the milliseconds, whether the query was shared, and the figures reported by the store when there are
   * any.
   */
  public function __construct(
    public readonly string $time,
    public readonly string $query,
  ) {
  }

}
