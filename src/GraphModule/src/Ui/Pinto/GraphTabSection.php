<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows one section of the Graph tab of an entity (graph_tab_section).
 *
 * The section shows a table, how long the search took, and how many nodes are not listed.
 *
 * The section has the styles of the Graph tab, such as the badges, also when shown without the tab.
 *
 * @internal
 */
#[Css('graph-tab.css')]
final class GraphTabSection {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string|\Stringable $title
   *   The section title, used as the title of the details element. The title contains the usage count of the node
   *   (UsageCounter), using the preset count settings, so the count is not always the number of rows.
   * @param array<string, mixed> $table
   *   The table of the nodes at the other end, with the path and the operations.
   * @param string|null $took
   *   The total milliseconds the section queries took, or NULL when the search was not profiled.
   * @param string|null $connection
   *   The name of the connection searched, when the store knows. NULL otherwise.
   * @param array{time: string, query: string}|null $search
   *   With per row timings, the time and query of the search. NULL otherwise.
   * @param int $unlisted
   *   How many nodes were found but are not listed, because the user cannot view the nodes.
   * @param bool $missingListed
   *   Whether the nodes of missing entities are listed (GraphSettings::$missingEntitiesListed). When not listed, the
   *   nodes of missing entities are counted in $unlisted.
   */
  public function __construct(
    public readonly string|\Stringable $title,
    public readonly array $table,
    public readonly ?string $took,
    public readonly ?string $connection,
    public readonly ?array $search,
    public readonly int $unlisted,
    public readonly bool $missingListed,
  ) {
  }

}
