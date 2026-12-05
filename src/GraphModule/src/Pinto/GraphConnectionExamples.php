<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows how to add a connection (graph_connection_examples).
 *
 * The examples are on the Connections page. The examples show the parameters in a services.yml, and $settings['graph']
 * in settings.php, which replaces the parameters. The two examples are side by side when there is room.
 *
 * @internal
 */
#[Css('graph-connection-examples.css')]
final class GraphConnectionExamples {

  use DrupalInvokableSlotsTrait;

  /**
   * @param string $connection
   *   The name of the example connection.
   * @param string $dsn
   *   The DSN of the example connection.
   */
  public function __construct(
    public readonly string $connection,
    public readonly string $dsn,
  ) {
  }

}
