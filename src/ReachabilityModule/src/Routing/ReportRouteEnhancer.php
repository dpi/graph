<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\Routing\EnhancerInterface;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Report\UrlHistories;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\Request;

/**
 * Passes the report of a route, and the URL of a route of a URL of a report, to the controller as objects.
 *
 * A route of a report has the report key in the REPORT default, such as the export route. The controller gets the
 * report as `$report` (ReachabilityReport). A route of a URL of a report also has the hash of the URL in the `{hash}`
 * parameter, such as the History route. The controller gets the URL as `$url` (ReportUrl).
 *
 * `url` is set only when the URL table has the hash with the use of the report. A route enhancer runs before the
 * access check of the route. So the 404 of an unknown hash comes from ReportUrlValueResolver, which runs after the
 * access check. A user without the permission of the report gets the same answer for every hash.
 *
 * @internal
 */
final readonly class ReportRouteEnhancer implements EnhancerInterface {

  /**
   * The route default with the key of the report of the route (ReachabilityReport).
   */
  public const REPORT = '_reachability_report';

  /**
   * @param \Closure(): \Drupal\reachability\Report\UrlHistories $histories
   *   Reads the URL table. The router creates every route enhancer for each request, so the service is created only
   *   for a route with a hash.
   */
  public function __construct(
    #[AutowireServiceClosure(UrlHistories::class)]
    private \Closure $histories,
  ) {
  }

  /**
   * Adds `report` and `url` to the route defaults of a route with the REPORT default.
   *
   * @phpstan-param array<string, mixed> $defaults
   * @phpstan-return array<string, mixed>
   */
  public function enhance(array $defaults, Request $request): array {
    $key = $defaults[self::REPORT] ?? NULL;
    $report = \is_string($key) ? ReachabilityReport::tryFrom($key) : NULL;
    if ($report === NULL) {
      return $defaults;
    }

    $defaults['report'] = $report;
    $hash = $defaults['hash'] ?? NULL;
    $url = \is_string($hash) ? ($this->histories)()->reportUrl($hash, $report) : NULL;
    if ($url !== NULL) {
      $defaults['url'] = $url;
    }

    return $defaults;
  }

}
