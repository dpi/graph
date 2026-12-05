<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export\Controller;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Exports every entry of a report in a format (ExportRoutes).
 *
 * The export has the same filters as the report page, but every page of entries. The entries are filtered by the
 * controller filters (FileReportControllerBase::filtered()) and by the entry props (PropsFilter). The arguments of
 * filtered() are resolved from the request, in the same way as the arguments of a controller.
 *
 * @internal
 */
final class ExportController implements ContainerInjectionInterface {

  public function __construct(
    private readonly Export\ReportExporter $exporter,
    private readonly ClassResolverInterface $classResolver,
    private readonly ArgumentResolverInterface $argumentResolver,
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
   *   The controller class of the report page.
   * @param string $filename
   *   The file name, without the extension.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request, with the filters of the report page in the URL query.
   * @param Reports\PropsFilter $propsFilter
   *   The props filter of the entries.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the site does not have the format, or the controller is not a report page controller.
   */
  public function __invoke(string $format, string $report, string $filename, Request $request, Reports\PropsFilter $propsFilter): Response {
    $exportFormat = $this->exporter->format($format);
    $controller = \is_subclass_of($report, Reports\Controller\FileReportControllerBase::class) ? $this->classResolver->getInstanceFromDefinition($report) : NULL;
    if ($exportFormat === NULL || !$controller instanceof Reports\Controller\FileReportControllerBase) {
      throw new NotFoundHttpException();
    }

    $filtered = $controller->filtered(...$this->argumentResolver->getArguments($request, $controller->filtered(...)));

    return $this->exporter->response($filtered->export(new Reports\ReportQuery(conditions: $propsFilter->conditions())), $exportFormat, $filename);
  }

}
