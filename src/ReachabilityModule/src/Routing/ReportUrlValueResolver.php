<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\reachability\Report\ReportUrl;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves a controller argument of the URL of a report, or answers 404.
 *
 * The argument type is ReportUrl. The URL is the request attribute with the name of the argument, which
 * ReportRouteEnhancer sets only when the URL table has the hash with the use of the report.
 *
 * The arguments of a controller are resolved after the access check of the route. So a user without the permission of
 * the report gets a 403 for every hash, and cannot tell a tracked URL from an unknown hash.
 *
 * @internal
 */
final readonly class ReportUrlValueResolver implements ValueResolverInterface {

  /**
   * @return list<\Drupal\reachability\Report\ReportUrl>
   *   The URL, or an empty list when the argument type is not ReportUrl.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the request has no URL of the report.
   */
  public function resolve(Request $request, ArgumentMetadata $argument): array {
    if ($argument->getType() !== ReportUrl::class || $argument->isVariadic()) {
      return [];
    }
    $url = $request->attributes->get($argument->getName());

    return [$url instanceof ReportUrl ? $url : throw new NotFoundHttpException()];
  }

}
