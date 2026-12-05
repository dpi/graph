<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;

/**
 * Shows an example adapter DSN on the Connections page (graph_connection_dsn).
 *
 * @internal
 */
final class GraphConnectionDsn {

  use DrupalInvokableSlotsTrait;

  public function __construct(
    public readonly string $dsn,
  ) {
  }

}
