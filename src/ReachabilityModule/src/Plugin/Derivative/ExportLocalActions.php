<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Derivative;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\reachability\Export;
use Drupal\reachability\Plugin\Menu\LocalAction\ExportLocalAction;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Derives the Export actions of the report pages.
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
    return static::createInstanceAutowired($container);
  }

  /**
   * @phpstan-param array<string, mixed> $base_plugin_definition
   *
   * @return array<string, array<string, mixed>>
   *   The actions, keyed by the export route name and the format id.
   */
  public function getDerivativeDefinitions($base_plugin_definition): array {
    $this->derivatives = [];
    if ($this->exporter === NULL) {
      return $this->derivatives;
    }

    foreach (ReachabilityReport::cases() as $report) {
      $name = $report->route() . Export\ExportRoutes::ROUTE_SUFFIX;
      if ($this->routeProvider->getRoutesByNames([$name]) === []) {
        continue;
      }
      foreach ($this->exporter->formats() as $id => $format) {
        $this->derivatives[$name . '.' . $id] = [
          'title' => new TranslatableMarkup('Export @format', ['@format' => $format->label()]),
          'route_name' => $name,
          'route_parameters' => ['format' => $id],
          'appears_on' => [$report->route()],
          'class' => ExportLocalAction::class,
        ] + $base_plugin_definition;
      }
    }

    return $this->derivatives;
  }

}
