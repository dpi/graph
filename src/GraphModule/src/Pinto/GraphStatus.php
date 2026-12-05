<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\Core\Template\Attribute;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\Asset\ExternalJs;

/**
 * Shows the graphs table on the Status page (graph_status).
 *
 * Every few seconds, the table pings the store of each graph again (htmx) and morphs the response into the table, by
 * id (the Idiomorph htmx extension, `morph`). Unchanged parts, such as the pulse of each indicator, stay as they are.
 * The table columns have fixed widths, so a refresh never moves them.
 *
 * Idiomorph is loaded as the browser build of the htmx extension from jsDelivr, at a fixed version, checked by hash
 * (Subresource Integrity), the same as the scripts of the Graph tab map (GraphMap).
 *
 * @internal
 */
#[Css('graph-status.css')]
#[ExternalJs(self::IDIOMORPH, attributes: ['integrity' => 'sha384-szktAZju9fwY15dZ6D2FKFN4eZoltuXiHStNDJWK9+FARrxJtquql828JzikODob', 'crossorigin' => 'anonymous'])]
final class GraphStatus {

  use DrupalInvokableSlotsTrait;

  public const IDIOMORPH = 'https://cdn.jsdelivr.net/npm/idiomorph@0.7.3/dist/idiomorph-ext.min.js';

  /**
   * @param string $id
   *   The table id, which each refresh selects and morphs.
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
