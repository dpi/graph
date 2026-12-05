<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows a badge on the Graph tab (graph_tab_badge), coloured by the node kind.
 *
 * @internal
 */
final class GraphTabBadge {

  use DrupalInvokableSlotsTrait;

  /**
   * @param array<string, mixed> $content
   *   The badge content, as a render array.
   * @param string $kind
   *   The node kind, from GraphEntities::kind().
   * @param list<string> $classes
   *   Extra classes for the badge.
   */
  public function __construct(
    public readonly array $content,
    public readonly string $kind,
    public readonly array $classes,
  ) {
  }

}
