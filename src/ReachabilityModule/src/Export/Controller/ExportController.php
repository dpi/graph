<?php

declare(strict_types=1);

namespace Drupal\reachability\Export\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\reachability\Export;
use Drupal\reachability\Report as Reports;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
   * Exports a report as a download.
   *
   * @param string $format
   *   The format id.
   * @param string $report
   *   The report key (ReachabilityReport).
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request, with the filter of the report page in the URL query.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the site does not have the format, or there is no such report.
   */
  public function __invoke(string $format, string $report, Request $request): Response {
    $exportFormat = $this->exporter->format($format);
    $reachabilityReport = Reports\ReachabilityReport::tryFrom($report);
    if ($exportFormat === NULL || $reachabilityReport === NULL) {
      throw new NotFoundHttpException();
    }

    return $this->exporter->response($this->urls->export($reachabilityReport, Reports\UrlFilter::fromQuery($request->query->all())), $exportFormat, 'reachability-' . $reachabilityReport->value);
  }

}
