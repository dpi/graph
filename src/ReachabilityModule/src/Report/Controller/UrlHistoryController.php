<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Builds the History page of a URL of a report (HistoryRoutes).
 *
 * @internal
 */
final readonly class UrlHistoryController implements ContainerInjectionInterface {

  public function __construct(
    private Reports\UrlHistoryView $view,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Builds the page.
   *
   * @phpstan-return array<string, mixed>
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the URL has no history in the report.
   *
   * @see \Drupal\reachability\Routing\ReportRouteEnhancer
   * @see \Drupal\reachability\Routing\ReportUrlValueResolver
   */
  public function __invoke(Reports\ReachabilityReport $report, Reports\ReportUrl $url): array {
    return $this->view->build($report, $url->hash, Url::fromRoute(HistoryRoutes::route($report), ['hash' => $url->hash])) ?? throw new NotFoundHttpException();
  }

}
