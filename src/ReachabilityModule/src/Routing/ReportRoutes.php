<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Drupal\reachability\Report\EnabledReports;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\Routing\RouteCollection;

/**
 * Removes the routes of disabled report pages (EnabledReports).
 *
 * @internal
 */
final class ReportRoutes extends RouteSubscriberBase {

  /**
   * The route of the page that lists the reports.
   */
  public const OVERVIEW = 'reachability.reports';

  public function __construct(
    private readonly EnabledReports $reports,
  ) {
  }

  public static function getSubscribedEvents(): array {
    // Runs before ExportRoutes, which has the default priority.
    return [RoutingEvents::ALTER => ['onAlterRoutes', 10]];
  }

  protected function alterRoutes(RouteCollection $collection): void {
    $enabled = $this->reports->all();
    foreach (ReachabilityReport::cases() as $report) {
      if (!\in_array($report, $enabled, TRUE)) {
        $collection->remove($report->route());
      }
    }
    if ($enabled === []) {
      $collection->remove(self::OVERVIEW);
    }
    else {
      // A user with the permission of any enabled report can see the overview.
      \array_map(static fn(ReachabilityReport $report): string => $report->permission(), $enabled)
          |> (static fn($x) => \implode('+', $x))
          |> (static fn($x) => $collection->get(self::OVERVIEW)?->setRequirement(key: '_permission', regex: $x,));
    }
  }

}
