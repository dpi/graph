<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Hook;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\EnabledReports;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Removes the menu links of disabled reports.
 *
 * The route of a disabled report is removed (AuditReportRoutes), so the menu link is removed too (EnabledReports). The
 * File audit menu and the File audit page list only the enabled reports.
 *
 * @internal
 */
final readonly class AuditReportLinks {

  public function __construct(
    private EnabledReports $reports,
  ) {
  }

  /**
   * Implements hook_menu_links_discovered_alter().
   *
   * @param array<string, array<string, mixed>> $links
   *   The menu links, keyed by id.
   */
  #[Hook('menu_links_discovered_alter')]
  public function menuLinksDiscoveredAlter(array &$links): void {
    foreach (AuditReport::cases() as $report) {
      if (!$this->reports->has($report)) {
        unset($links[$report->route()]);
      }
    }
  }

}
