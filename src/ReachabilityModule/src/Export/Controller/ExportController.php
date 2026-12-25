<?php

declare(strict_types=1);

namespace Drupal\reachability\Export\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\reachability\Export;
use Drupal\reachability\Report as Reports;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports every URL of a report in a format (ExportRoutes).
 *
 * The export has the same filter as the report page (UrlFilter), but every page of URLs.
 *
 * @internal
 */
final class ExportController implements ContainerInjectionInterface {

  public function __construct(
    private readonly Export\ReportExporter $exporter,
    private readonly Reports\UrlReport $urls,
  ) {
  }

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Exports a report as a download, with the filter of the report page.
   *
   * @see \Drupal\reachability\Export\FormatConverter
   * @see \Drupal\reachability\Routing\ReportRouteEnhancer
   * @see \Drupal\reachability\Routing\UrlFilterValueResolver
   */
  public function __invoke(Export\ExportFormatInterface $format, Reports\ReachabilityReport $report, Reports\UrlFilter $filter = new Reports\UrlFilter()): Response {
    return $this->exporter->response($this->urls->export($report, $filter), $format, 'reachability-' . $report->value);
  }

}
