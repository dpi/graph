<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\Controller;

use Drupal\auditfiles\Report as Reports;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves a controller argument of a report filter from the URL query.
 *
 * The argument type is a class that implements QueryFilterInterface, such as PropsFilter or DiskFileFilter. The filter
 * is read from the query of the request (QueryFilterInterface::fromQuery()), so an invalid value is skipped rather
 * than a 404 response.
 *
 * Symfony maps a query to an object with `#[MapQueryString]`, but Drupal does not register the resolver of the
 * attribute (RequestPayloadValueResolver). AuditfilesServiceProvider adds this resolver to the argument resolver of
 * the site, before the resolver of default values.
 *
 * @internal
 */
final readonly class QueryFilterValueResolver implements ValueResolverInterface {

  /**
   * @return list<Reports\QueryFilterInterface>
   *   The filter, or an empty list when the argument type is not a filter class.
   */
  public function resolve(Request $request, ArgumentMetadata $argument): array {
    $type = $argument->getType();
    if ($type === NULL || $argument->isVariadic() || !\is_subclass_of($type, Reports\QueryFilterInterface::class)) {
      return [];
    }

    return [$type::fromQuery($request->query->all())];
  }

}
