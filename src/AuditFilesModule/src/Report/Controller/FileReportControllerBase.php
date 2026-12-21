<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\Controller;

use Drupal\auditfiles\Form\ReportFilterForm;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;

/**
 * Base class for the controller of a report page.
 *
 * The page renders the report object (report()), which has a page of the report entries (FileReportInterface). The
 * form that filters the entries by props (ReportFilterForm) is above the report.
 *
 * The export (ExportController) has every entry of the report, with the filters of the request (filtered(),
 * PropsFilter).
 *
 * The arguments of report() and filtered() are resolved from the request, in the same way as the arguments of a
 * controller. A subclass adds optional parameters, such as a filter that implements QueryFilterInterface:
 * `report(Reports\PropsFilter $propsFilter = new Reports\PropsFilter())`. The default is used without a request, such as in
 * a test.
 *
 * @internal
 */
abstract class FileReportControllerBase implements ContainerInjectionInterface {

  /**
   * Whether the export links of the page are local actions (ExportLocalActions).
   *
   * FALSE for a page that builds the export links in the report. For example, the filters of a page can change without reloading
   * the page, and a local action would keep the old filter.
   */
  public const EXPORT_LOCAL_ACTION = TRUE;

  /**
   * Whether the page has the form that filters the entries by props (ReportFilterForm).
   *
   * FALSE for a page whose entries are not nodes.
   */
  public const PROPS_FILTER = TRUE;

  /**
   * Builds the form that filters the entries by props.
   *
   * The form builder is set in create(), in addition to the services of the subclass. The subclass service is defined
   * with the services of the report (AuditReport::services()).
   */
  private ?FormBuilderInterface $formBuilder = NULL;

  /**
   * Resolves the arguments of report() from the request.
   *
   * The argument resolver is set in create(), together with the form builder.
   */
  private ?ArgumentResolverInterface $argumentResolver = NULL;

  /**
   * Logs the error when the graph cannot be read.
   *
   * The logger is set in create(), together with the form builder.
   */
  private ?LoggerInterface $logger = NULL;

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    $controller->formBuilder = $container->get('form_builder');
    $argumentResolver = $container->get(ArgumentResolverInterface::class);
    \assert($argumentResolver instanceof ArgumentResolverInterface);
    $controller->argumentResolver = $argumentResolver;
    $logger = $container->get('logger.channel.auditfiles');
    \assert($logger instanceof LoggerInterface);
    $controller->logger = $logger;

    return $controller;
  }

  /**
   * Builds the report object, with the page of entries of the request.
   */
  abstract public function report(): Reports\FileReportPageInterface;

  /**
   * Builds the report with the filters of the request, for the report export.
   *
   * @return Reports\FileReportInterface<Reports\EntryCollection<object>>
   *   The report.
   */
  abstract public function filtered(): Reports\FileReportInterface;

  /**
   * Builds the report page.
   *
   * Without a request or an argument resolver, such as in a test, report() is called with the defaults.
   *
   * When the graph cannot be read, the page has a message in place of the report, and the error is logged. For example,
   * a graph that was never built has no schema.
   *
   * @phpstan-return array<string, mixed>
   */
  final public function __invoke(?Request $request = NULL): array {
    $arguments = $request === NULL || $this->argumentResolver === NULL ? [] : $this->argumentResolver->getArguments($request, $this->report(...));
    try {
      $report = $this->report(...$arguments)();
    }
    catch (\Exception $e) {
      $this->logger?->warning('The report of @controller could not read the graph: @message', [
        '@controller' => static::class,
        '@message' => $e->getMessage(),
      ]);

      return [
        '#markup' => '<p>' . new TranslatableMarkup('The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.') . '</p>',
        // The graph changes without invalidating any cache tag.
        '#cache' => ['max-age' => 0],
      ];
    }
    if (!static::PROPS_FILTER || $this->formBuilder === NULL) {
      return $report;
    }

    return [
      'filter' => $this->formBuilder->getForm(ReportFilterForm::class),
      'report' => $report,
    ];
  }

}
