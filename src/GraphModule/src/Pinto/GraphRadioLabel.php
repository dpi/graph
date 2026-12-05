<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows a name next to a table radio, as the radio label (graph_radio_label).
 *
 * On the Graphs page, the graph label is shown next to the radio that chooses the default graph.
 *
 * @internal
 */
final class GraphRadioLabel {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $name
   *   The name, such as the graph label.
   * @param string $radio
   *   The id of the radio.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $radio,
  ) {
  }

}
