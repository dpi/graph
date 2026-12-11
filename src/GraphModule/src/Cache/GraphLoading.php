<?php

declare(strict_types=1);

namespace Drupal\graph\Cache;

/**
 * Stores whether a graph load command runs in the current process.
 *
 * @internal
 */
final class GraphLoading {

  private bool $enabled = FALSE;

  public function enable(): void {
    $this->enabled = TRUE;
  }

  public function disable(): void {
    $this->enabled = FALSE;
  }

  public function isEnabled(): bool {
    return $this->enabled;
  }

}
