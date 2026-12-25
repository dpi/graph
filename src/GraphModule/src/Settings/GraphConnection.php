<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

/**
 * A graph connection of the site, as a route gets the connection from the name in the path.
 *
 * @internal
 */
final readonly class GraphConnection {

  /**
   * @param string $name
   *   The connection name, such as `drupal`.
   * @param string $scheme
   *   The DSN scheme of the connection, such as `falkordb`.
   */
  private function __construct(
    public string $name,
    public string $scheme,
  ) {
  }

  public static function of(string $name, string $scheme): self {
    return new self(
      name: $name,
      scheme: $scheme,
    );
  }

}
