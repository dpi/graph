<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Plugin\Derivative;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Plugin\Menu\LocalAction\ExportLocalAction;
use Drupal\auditfiles\Report as Reports;
use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Derives the Export actions of the report pages.
 *
 * Each report page gets an Export action for each format, linked to the report export (ExportRoutes). No action is
 * derived without the exporter (AuditfilesServiceProvider). A page that builds the export links in the report gets no action
 * (FileReportControllerBase::EXPORT_LOCAL_ACTION).
 *
 * @internal
 */
final class ExportLocalActions extends DeriverBase implements ContainerDeriverInterface {

  use AutowiredInstanceTrait;

  public function __construct(
    private readonly ?Export\ReportExporter $exporter,
    private readonly RouteProviderInterface $routeProvider,
  ) {
  }

  public static function create(ContainerInterface $container, $base_plugin_id): static {
    // The exporter is NULL without a format.
    return static::createInstanceAutowired($container);
  }

  /**
   * @param array<string, mixed> $base_plugin_definition
   *   The definition of the base plugin.
   *
   * @return array<string, array<string, mixed>>
   *   The actions, keyed by the export route name and the format id.
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives = [];
    if ($this->exporter === NULL) {
      return $this->derivatives;
    }
    foreach ($this->routeProvider->getAllRoutes() as $name => $route) {
      $report = $route->getDefault('report');
      if (!\is_string($name) || $route->getDefault('_controller') !== Export\Controller\ExportController::class || !\is_string($report) || !\is_subclass_of($report, Reports\Controller\FileReportControllerBase::class) || !$report::EXPORT_LOCAL_ACTION) {
        continue;
      }
      foreach ($this->exporter->formats() as $id => $format) {
        $this->derivatives[$name . '.' . $id] = [
          'title' => new TranslatableMarkup('Export @format', ['@format' => $format->label()]),
          'route_name' => $name,
          'route_parameters' => ['format' => $id],
          'appears_on' => [\substr($name, 0, -\strlen(Export\ExportRoutes::ROUTE_SUFFIX))],
          'class' => ExportLocalAction::class,
        ] + $base_plugin_definition;
      }
    }

    return $this->derivatives;
  }

}
