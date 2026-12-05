<?php

declare(strict_types=1);

namespace Drupal\graph\Permissions;

use Drupal\graph\Ui\GraphTabAccess;

/**
 * Defines the module permissions that are not in graph.permissions.yml.
 *
 * The permission callback (permission_callbacks) adds the Graph tab and map permissions, when there is a GraphTabAccess
 * service. The GraphTabAccess service exists only when the UI is enabled.
 *
 * @internal
 */
final readonly class GraphPermissions {

  public function __construct(
    private ?GraphTabAccess $tabAccess = NULL,
  ) {
  }

  /**
   * @return array<string, array<string, mixed>>
   *   The permissions, keyed by name.
   */
  public function permissions(): array {
    return $this->tabAccess?->permissions() ?? [];
  }

}
