<?php

declare(strict_types=1);

namespace Drupal\graph\Hook;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use function Safe\preg_replace;

/**
 * Adds a status report entry per graph connection, with the heartbeat.
 *
 * Each entry shows OK and the milliseconds of a round trip, or a warning with the reason the check failed.
 *
 * @internal
 */
final class GraphRequirements {

  use StringTranslationTrait;

  public function __construct(
    private readonly Bridge\Health\ConnectionChecker $checker,
  ) {
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   One entry per connection.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $requirements = [];
    foreach ($this->checker->checkAll() as $health) {
      // Show the adapter class only, never the DSN, which may contain credentials.
      $where = $health->adapter === NULL
        ? $this->t('An adapter that could not be built')
        : $this->t('<code>@class</code>', ['@class' => $health->adapter]);
      $requirements['graph_connection_' . preg_replace('/[^a-z0-9_]/', '_', \strtolower($health->name))] = [
        'title' => $this->t('Graph connection %name', ['%name' => $health->name]),
        'value' => $health->ok()
          ? $this->t('OK, @ms ms', ['@ms' => \number_format($health->ms, 2)])
          : $this->t('Failed after @ms ms', ['@ms' => \number_format($health->ms, 2)]),
        'description' => $health->ok() ? $where : $this->t('@where: @error', ['@where' => $where, '@error' => $health->error ?? '']),
        'severity' => $health->ok() ? RequirementSeverity::OK : RequirementSeverity::Warning,
      ];
    }

    return $requirements;
  }

}
