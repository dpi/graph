<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\reachability\Form\ReportFilterForm;
use Drupal\reachability\Report as Reports;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base class for the controller of a report page.
 *
 * @internal
 */
abstract class ReportControllerBase implements ContainerInjectionInterface {

  /**
   * The report of the page.
   */
  public const Reports\ReachabilityReport REPORT = Reports\ReachabilityReport::Links;

  /**
   * Builds the form that filters the URLs.
   *
   * The form builder is set in create(), in addition to the services of the subclass.
   */
  private ?FormBuilderInterface $formBuilder = NULL;

  final public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    $controller->formBuilder = $container->get('form_builder');

    return $controller;
  }

  /**
   * Builds the report object, with the page of URLs that the pager asks for.
   */
  abstract public function report(Reports\UrlFilter $filter = new Reports\UrlFilter()): Reports\ReportPageInterface;

  /**
   * Builds the report page.
   *
   * Without a request, such as in a test, the report has no filter.
   *
   * @phpstan-return array<string, mixed>
   */
  final public function __invoke(?Request $request = NULL): array {
    $build = $this->report(Reports\UrlFilter::fromQuery($request?->query->all() ?? []))();
    if ($this->formBuilder === NULL) {
      return $build;
    }

    return [
      'filter' => $this->formBuilder->getForm(ReportFilterForm::class, static::REPORT),
      'report' => $build,
    ];
  }

}
