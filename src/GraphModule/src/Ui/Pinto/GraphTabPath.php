<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows how a usage on the Graph tab is made (graph_tab_path).
 *
 * The path shows the fields of each reference, with the carriers between the fields, but not the two ends: field ›
 * carrier › field ...
 *
 * @internal
 */
final class GraphTabPath {

  use DrupalInvokableSlotsTrait;

  /**
   * @param list<array{carrier: array<string, mixed>|null, fields: string}> $edges
   *   Each reference: the carrier the reference comes from, as a badge, or NULL for the first reference. Then the labels
   *   of the fields that contain the reference.
   */
  public function __construct(
    public readonly array $edges,
  ) {
  }

}
