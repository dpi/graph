<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The enabled file audit reports.
 *
 * The enabled reports are built into the AuditReport::ENABLED container parameter, so no config is read at runtime.
 * Changing the `reports` setting of auditfiles.settings rebuilds the container and the routes
 * (AuditedGraphSubscriber).
 *
 * @internal
 */
final readonly class EnabledReports {

  /**
   * @param list<string> $enabled
   *   The enabled report keys (AuditReport), as built into the container.
   */
  public function __construct(
    #[Autowire(param: AuditReport::ENABLED)]
    private array $enabled,
  ) {
  }

  /**
   * Checks whether a report is enabled.
   */
  public function has(AuditReport $report): bool {
    return \in_array($report->value, $this->enabled, TRUE);
  }

  /**
   * Gets the enabled reports.
   *
   * @return list<\Drupal\auditfiles\AuditReport>
   *   The reports, in the order of the cases.
   */
  public function all(): array {
    return \array_filter(AuditReport::cases(), $this->has(...)) |> \array_values(...);
  }

  /**
   * Gets the enabled checks (AuditReport::isCheck()).
   *
   * @return list<\Drupal\auditfiles\AuditReport>
   *   The checks, in the order of the cases.
   */
  public function checks(): array {
    return \array_filter($this->all(), static fn(AuditReport $report): bool => $report->isCheck()) |> \array_values(...);
  }

  /**
   * Gets the enabled listings.
   *
   * A listing lists every item of one record.
   *
   * @return array<string, \Drupal\auditfiles\AuditReport>
   *   The listings, keyed by record (AuditReport::record()).
   */
  public function listings(): array {
    $listings = [];
    foreach ($this->all() as $report) {
      if (!$report->isCheck()) {
        $listings[$report->record()] = $report;
      }
    }

    return $listings;
  }

}
