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
   * $report is the report key (ReachabilityReport), and $hash the hash of the URL.
   *
   * @phpstan-return array<string, mixed>
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When there is no such report, or the URL is not a URL of the report.
   */
  public function __invoke(string $report, string $hash): array {
    $reachabilityReport = self::report($report);

    return $this->view->build($reachabilityReport, $hash, Url::fromRoute(HistoryRoutes::route($reachabilityReport), ['hash' => $hash])) ?? throw new NotFoundHttpException();
  }

  /**
   * Gets a report by key.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When there is no such report.
   */
  private static function report(string $report): Reports\ReachabilityReport {
    return Reports\ReachabilityReport::tryFrom($report) ?? throw new NotFoundHttpException();
  }

}
