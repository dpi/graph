<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Menu\LocalTaskDefault;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Report\EnabledReports;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Routing\ReportRoutes;

/**
 * Adds the menu links and tabs of the enabled reports.
 *
 * The id of the menu link and of the tab of a report is the route name of the report page.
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
   * The Reachability link is under Reports, and lists a link for each enabled report.
   *
   * @phpstan-param array<string, array<string, mixed>> $links
   */
  #[Hook('menu_links_discovered_alter')]
  public function menuLinksDiscoveredAlter(array &$links): void {
    if ($this->reports->all() === []) {
      return;
    }

    $links[ReportRoutes::OVERVIEW] = [
      'title' => new TranslatableMarkup('Reachability'),
      'description' => new TranslatableMarkup('The URLs of other sites that the site uses, by how the site uses each URL.'),
      'parent' => 'system.admin_reports',
      'route_name' => ReportRoutes::OVERVIEW,
      'provider' => 'reachability',
    ];
    foreach ($this->enabled() as $weight => $report) {
      $links[$report->route()] = [
        'title' => $report->label(),
        'description' => $report->description(),
        'parent' => ReportRoutes::OVERVIEW,
        'route_name' => $report->route(),
        'weight' => $weight,
        'provider' => 'reachability',
      ];
    }
  }

  /**
   * Implements hook_local_tasks_alter().
   *
   * Each report page has a tab for each enabled report. The tabs are on the page of the first enabled report.
   *
   * @phpstan-param array<string, array<string, mixed>> $local_tasks
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$local_tasks): void {
    $enabled = $this->enabled();
    $base = \array_first($enabled)?->route();
    foreach ($enabled as $weight => $report) {
      $local_tasks[$report->route()] = [
        'id' => $report->route(),
        'provider' => 'reachability',
        'class' => LocalTaskDefault::class,
        'route_name' => $report->route(),
        'route_parameters' => [],
        'base_route' => $base,
        'parent_id' => NULL,
        'title' => $report->label(),
        'weight' => $weight,
        'options' => [],
      ];
    }
  }

  /**
   * Gets the enabled reports, keyed by the weight of the report link and tab.
   *
   * @return array<int, \Drupal\reachability\Report\ReachabilityReport>
   *   The reports, in the order of the cases. The weight of a report is the position of the report in the cases.
   */
  private function enabled(): array {
    return \array_filter(ReachabilityReport::cases(), $this->reports->has(...));
  }

}
