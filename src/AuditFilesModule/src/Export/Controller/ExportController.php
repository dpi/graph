<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export\Controller;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;

/**
 * Exports every entry of a report in a format (ExportRoutes).
 *
 * The export has the same filters as the report page, but every page of entries. The entries are filtered by the
 * controller filters (FileReportControllerBase::filtered()) and by the entry props (PropsFilter). The arguments of
 * filtered() are resolved from the request, in the same way as the arguments of a controller.
 *
 * When the graph cannot be read, the export redirects to the report page with an error message, and the error is
 * logged.
 *
 * @internal
 */
final class ExportController implements ContainerInjectionInterface {

  public function __construct(
    private readonly Export\ReportExporter $exporter,
    private readonly ArgumentResolverInterface $argumentResolver,
    private readonly MessengerInterface $messenger,
    private readonly RouteMatchInterface $routeMatch,
    #[Autowire(service: 'logger.channel.auditfiles')]
    private readonly LoggerInterface $logger,
  ) {
  }

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Exports a report as a download, with the filters of the report page.
   *
   * $report is the controller of the report page, and $filename is the file name without the extension.
   *
   * @see Export\FormatConverter
   * @see Export\ReportControllerConverter
   */
  public function __invoke(Export\ExportFormatInterface $format, Reports\Controller\FileReportControllerBase $report, string $filename, Request $request, Reports\PropsFilter $propsFilter): Response {
    $filtered = $report->filtered(...$this->argumentResolver->getArguments($request, $report->filtered(...)));
    $table = $filtered->export(new Reports\ReportQuery(conditions: $propsFilter->conditions()));
    try {
      $table->read();
    }
    catch (\Exception $e) {
      $this->logger->warning('The export of @controller could not read the graph: @message', [
        '@controller' => $report::class,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger->addError(new TranslatableMarkup('The report cannot be exported, because the graph cannot be read.'));
      $route = \substr((string) $this->routeMatch->getRouteName(), 0, -\strlen(Export\ExportRoutes::ROUTE_SUFFIX));

      return new LocalRedirectResponse(Url::fromRoute($route, options: ['query' => $request->query->all()])->toString());
    }

    return $this->exporter->response($table, $format, $filename);
  }

}
