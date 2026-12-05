<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\Core\Template\Attribute;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows how many nodes or edges a namespace has (graph_namespace_count).
 *
 * The count is on the Namespaces page of a connection. The count is found by id, and the count loaded later replaces
 * the placeholder.
 *
 * @internal
 */
final class GraphNamespaceCount {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $id
   *   The element id.
   * @param string|\Stringable $count
   *   The count, or a placeholder until the count is loaded.
   * @param \Drupal\Core\Template\Attribute $attributes
   *   The other attributes, including the request that loads the count, if any.
   */
  public function __construct(
    public readonly string $id,
    public readonly string|\Stringable $count,
    public readonly Attribute $attributes,
  ) {
  }

}
