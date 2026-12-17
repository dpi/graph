<?php

declare(strict_types=1);

namespace Drupal\reachability\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\reachability\Report\EnabledReports;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Routing\ReportRoutes;

/**
 * Removes the menu links and tabs of disabled reports.
 *
 * @internal
 */
final readonly class ReportLinks {

  public function __construct(
    private EnabledReports $reports,
  ) {
  }

  /**
   * Implements hook_menu_links_discovered_alter().
   *
   * @phpstan-param array<string, array<string, mixed>> $links
   */
  #[Hook('menu_links_discovered_alter')]
  public function menuLinksDiscoveredAlter(array &$links): void {
    foreach (ReachabilityReport::cases() as $report) {
      if (!$this->reports->has($report)) {
        unset($links[$report->route()]);
      }
    }
    if ($this->reports->all() === []) {
      unset($links[ReportRoutes::OVERVIEW]);
    }
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * @phpstan-param array<string, array<string, mixed>> $local_tasks
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$local_tasks): void {
    foreach (ReachabilityReport::cases() as $report) {
      if (!$this->reports->has($report)) {
        unset($local_tasks[$report->route()]);
      }
    }
  }

}
