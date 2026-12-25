<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\reachability\Report\UrlFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves a controller argument of the filter of a report from the URL query.
 *
 * The argument type is UrlFilter. The filter is read from the query of the request (UrlFilter::fromQuery()), so an
 * invalid value is skipped and the response is not a 404.
 *
 * Symfony maps a query to an object with `#[MapQueryString]`, but Drupal does not register the resolver of the
 * attribute (RequestPayloadValueResolver). ReachabilityServiceProvider adds this resolver to the argument resolver of
 * the site, before the resolver of default values.
 *
 * @internal
 */
final readonly class UrlFilterValueResolver implements ValueResolverInterface {

  /**
   * @return list<\Drupal\reachability\Report\UrlFilter>
   *   The filter, or an empty list when the argument type is not UrlFilter.
   */
  public function resolve(Request $request, ArgumentMetadata $argument): array {
    return $argument->getType() === UrlFilter::class && !$argument->isVariadic() ? [UrlFilter::fromQuery($request->query->all())] : [];
  }

}
