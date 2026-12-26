<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Drupal\Core\EventSubscriber\MainContentViewSubscriber;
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
   * The header that htmx adds to each request.
   */
  public const string HTMX_HEADER = 'HX-Request';

  /**
   * The URL query keys that htmx adds to a GET request.
   */
  public const HTMX_KEYS = [
    'ajax_page_state',
    MainContentViewSubscriber::WRAPPER_FORMAT,
  ];

  /**
   * Resolves the filter, and removes the htmx keys and the empty filter keys from the query of an htmx request.
   *
   * A list of the filter form sends an htmx GET request with every field of the filter. Core adds the assets that the
   * page has to the query of such a request (`ajax_page_state`), and stores the assets as a request attribute. The
   * pager links and the sort links of the table copy the query of the request. So the keys are removed from the
   * query. Views removes the same keys from an AJAX request of a view.
   *
   * @return list<\Drupal\reachability\Report\UrlFilter>
   *   The filter, or an empty list when the argument type is not UrlFilter.
   */
  public function resolve(Request $request, ArgumentMetadata $argument): array {
    if ($argument->getType() !== UrlFilter::class || $argument->isVariadic()) {
      return [];
    }
    if ($request->headers->has(self::HTMX_HEADER)) {
      $query = $request->query->all();
      foreach (UrlFilter::KEYS as $key) {
        if (($query[$key] ?? NULL) === '') {
          $request->query->remove($key);
        }
      }
      foreach (self::HTMX_KEYS as $key) {
        $request->query->remove($key);
      }
    }

    return [UrlFilter::fromQuery($request->query->all())];
  }

}
