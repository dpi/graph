<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\Core\Template\Attribute;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows the Empty or Delete button of a namespace (graph_namespace_button).
 *
 * The button is on the Namespaces page of a connection.
 *
 * @internal
 */
final class GraphNamespaceButton {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string|\Stringable $label
   *   The button text.
   * @param \Drupal\Core\Template\Attribute $attributes
   *   The button attributes, which define the request the button sends.
   */
  public function __construct(
    public readonly string|\Stringable $label,
    public readonly Attribute $attributes,
  ) {
  }

}
