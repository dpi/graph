<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds an export route for each report page.
 *
 * Each route of a report page (FileReportControllerBase) gets an export route (ExportController). The export route
 * name is the report route name with ROUTE_SUFFIX. The export path is the report path with `/export/{format}`, for
 * each format of the exporter. The export route has the same requirements as the report route, such as the
 * permission.
 *
 * AuditfilesServiceProvider defines this subscriber only with the exporter. So without a format, the reports have no
 * export routes.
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
    foreach ($collection->all() as $name => $route) {
      $controller = $route->getDefault('_controller');
      $controller = \is_string($controller) ? \ltrim($controller, '\\') : '';
      if (!\is_subclass_of($controller, Reports\Controller\FileReportControllerBase::class)) {
        continue;
      }
      $collection->add($name . self::ROUTE_SUFFIX, new Route(
        path: $route->getPath() . '/export/{' . FormatConverter::PARAMETER . '}',
        defaults: [
          '_controller' => Export\Controller\ExportController::class,
          '_title' => $route->getDefault('_title'),
          ReportControllerConverter::PARAMETER => $controller,
          'filename' => \basename($route->getPath()),
        ],
        requirements: [FormatConverter::PARAMETER => $formats] + $route->getRequirements(),
        options: [
          'parameters' => [
            FormatConverter::PARAMETER => ['type' => FormatConverter::class],
            ReportControllerConverter::PARAMETER => ['type' => ReportControllerConverter::class],
          ],
        ] + $route->getOptions(),
      ));
    }
  }

}
