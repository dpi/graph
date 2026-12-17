<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The enabled reachability reports.
 *
 * @internal
 */
final readonly class EnabledReports {

  /**
   * @param list<string> $enabled
   *   The enabled report keys (ReachabilityReport), as built into the container.
   */
  public function __construct(
    #[Autowire(param: ReachabilityReport::ENABLED)]
    private array $enabled,
  ) {
  }

  /**
   * Checks whether a report is enabled.
   */
  public function has(ReachabilityReport $report): bool {
    return \in_array($report->value, $this->enabled, TRUE);
  }

  /**
   * Gets the enabled reports.
   *
   * @return list<\Drupal\reachability\Report\ReachabilityReport>
   *   The reports, in the order of the cases.
   */
  public function all(): array {
    return \array_filter(ReachabilityReport::cases(), $this->has(...)) |> \array_values(...);
  }

}
