<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\Controller;

use Drupal\auditfiles\Form\ReportFilterForm;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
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

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    $controller->formBuilder = $container->get('form_builder');
    $argumentResolver = $container->get(ArgumentResolverInterface::class);
    \assert($argumentResolver instanceof ArgumentResolverInterface);
    $controller->argumentResolver = $argumentResolver;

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
   * @phpstan-return array<string, mixed>
   */
  final public function __invoke(?Request $request = NULL): array {
    $report = ($request === NULL || $this->argumentResolver === NULL ? $this->report() : $this->report(...$this->argumentResolver->getArguments($request, $this->report(...))))();
    if (!static::PROPS_FILTER || $this->formBuilder === NULL) {
      return $report;
    }

    return [
      'filter' => $this->formBuilder->getForm(ReportFilterForm::class),
      'report' => $report,
    ];
  }

}
