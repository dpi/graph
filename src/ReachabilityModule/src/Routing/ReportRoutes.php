<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\Core\Routing\RoutingEvents;
use Drupal\reachability\Report\EnabledReports;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\system\Controller\SystemController;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Route;

/**
 * Adds the routes of the enabled report pages (EnabledReports), and of the page that lists the reports.
 *
 * The subscriber is removed when the UI is disabled (ReachabilityUiPass), so with the UI disabled there are no report
 * routes. HistoryRoutes and ExportRoutes add a route for each report route, later in the route build.
 *
 * @internal
 */
final readonly class ReportRoutes implements EventSubscriberInterface {

  /**
   * The route of the page that lists the reports.
   */
  public const OVERVIEW = 'reachability.reports';

  /**
   * The path of the page that lists the reports. The path of each report is under this path.
   */
  private const PATH = '/admin/reports/reachability';

  public function __construct(
    private EnabledReports $reports,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [RoutingEvents::DYNAMIC => 'onDynamicRoutes'];
  }

  public function onDynamicRoutes(RouteBuildEvent $event): void {
    $enabled = $this->reports->all();
    if ($enabled === []) {
      return;
    }

    $collection = $event->getRouteCollection();
    $collection->add(self::OVERVIEW, new Route(
      path: self::PATH,
      defaults: [
        '_controller' => SystemController::class . '::systemAdminMenuBlockPage',
        '_title' => 'Reachability',
      ],
      // A user with the permission of any enabled report can see the overview.
      requirements: ['_permission' => \implode('+', \array_map(static fn(ReachabilityReport $report): string => $report->permission(), $enabled))],
    ));
    foreach ($enabled as $report) {
      $collection->add($report->route(), new Route(
        path: self::PATH . '/' . $report->value,
        defaults: [
          // The leading backslash makes the class resolver call create() of the controller, which adds the filter form
          // builder. Without the backslash, the class resolver returns the service.
          '_controller' => '\\' . $report->controller(),
          '_title' => $report->label()->getUntranslatedString(),
        ],
        requirements: ['_permission' => $report->permission()],
      ));
    }
  }

}
