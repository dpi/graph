<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Routing;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\EnabledReports;
use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * Removes the routes of disabled report pages (EnabledReports).
 *
 * The routes are removed before ExportRoutes adds an export route for each report route. So a disabled report has no
 * page and no export.
 *
 * @internal
 */
final class AuditReportRoutes extends RouteSubscriberBase {

  public function __construct(
    private readonly EnabledReports $reports,
  ) {
  }

  public static function getSubscribedEvents(): array {
    // Runs before ExportRoutes, which has the default priority.
    return [RoutingEvents::ALTER => ['onAlterRoutes', 10]];
  }

  protected function alterRoutes(RouteCollection $collection): void {
    foreach (AuditReport::cases() as $report) {
      if (!$this->reports->has($report)) {
        $collection->remove($report->route());
      }
    }
  }

}
