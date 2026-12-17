<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

/**
 * Thrown when there is no graph to read the URLs from (CheckedGraph).
 *
 * @internal
 */
final class NoGraphException extends \RuntimeException {

  public static function create(): self {
    return new self('There is no graph to read the URLs from. Choose a default graph on the graph settings page, or set the graph of reachability.settings.');
  }

}
