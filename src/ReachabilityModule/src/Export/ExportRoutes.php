<?php

declare(strict_types=1);

namespace Drupal\reachability\Export;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds an export route for each report page.
 *
 * @internal
 */
final class ExportRoutes extends RouteSubscriberBase {

  /**
   * The suffix that is added to the report route name to make the export route name.
   */
  public const ROUTE_SUFFIX = '.export';

  public function __construct(
    private readonly ReportExporter $exporter,
  ) {
  }

  protected function alterRoutes(RouteCollection $collection): void {
    $formats = \implode('|', \array_map(static fn(string $id): string => \preg_quote($id, '#'), \array_keys($this->exporter->formats())));
    foreach (ReachabilityReport::cases() as $report) {
      $route = $collection->get($report->route());
      if ($route === NULL) {
        continue;
      }
      $collection->add($report->route() . self::ROUTE_SUFFIX, new Route(
        path: $route->getPath() . '/export/{format}',
        defaults: [
          '_controller' => Controller\ExportController::class,
          '_title' => $route->getDefault('_title'),
          'report' => $report->value,
        ],
        requirements: ['format' => $formats] + $route->getRequirements(),
        options: $route->getOptions(),
      ));
    }
  }

}
