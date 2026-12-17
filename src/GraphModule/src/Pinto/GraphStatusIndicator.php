<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\Asset\Js;

/**
 * Shows whether the store of a graph responds (graph_status_indicator).
 *
 * The indicator is on the Status page. The indicator is a pulsing circle, green when the store responds and red when
 * the store does not, next to the response. Each pulse keeps time with the page's clock, so a refresh of the Status
 * page does not restart the pulse.
 *
 * @internal
 */
#[Css('graph-status-indicator.css')]
#[Js('graph-status-indicator.js')]
final class GraphStatusIndicator {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $id
   *   The indicator id.
   * @param bool $ok
   *   Whether the store responds.
   * @param string|\Stringable $label
   *   The response, such as how long the round trip took.
   */
  public function __construct(
    public readonly string $id,
    public readonly bool $ok,
    public readonly string|\Stringable $label,
  ) {
  }

}
