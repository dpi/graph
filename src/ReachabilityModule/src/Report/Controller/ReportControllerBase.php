<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\reachability\Form\ReportFilterForm;
use Drupal\reachability\Report as Reports;
use Symfony\Component\DependencyInjection\ContainerInterface;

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
   * @phpstan-return array<string, mixed>
   *
   * @see \Drupal\reachability\Routing\UrlFilterValueResolver
   */
  final public function __invoke(Reports\UrlFilter $filter = new Reports\UrlFilter()): array {
    $build = $this->report($filter)();
    if ($this->formBuilder === NULL) {
      return $build;
    }

    return [
      'filter' => $this->formBuilder->getForm(ReportFilterForm::class, static::REPORT),
      'report' => $build,
    ];
  }

}
