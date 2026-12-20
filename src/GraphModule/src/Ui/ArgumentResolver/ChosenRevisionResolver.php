<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\ArgumentResolver;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Settings\GraphRevisions;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves a controller argument of the type RevisionState from the URL query.
 *
 * The value is the revision state in `?revision=` (GraphRevisions::fromQuery()). A value that is not a state the default
 * graph records gives the default revision, so the response is never a 404 because of the query.
 *
 * GraphUiPass adds this resolver to the argument resolver of the site, before the resolver of default values.
 *
 * @see \Drupal\graph\Settings\GraphRevisions::fromQuery()
 * @see \Drupal\graph\Ui\GraphUiPass
 * @see \Drupal\graph\Ui\Controller\GraphController::__invoke()
 * @see \Drupal\graph\Ui\Controller\EntityGraphController::__invoke()
 * @see \Drupal\graph\Ui\Controller\GraphNeighborhoodController::__invoke()
 *
 * @internal
 */
final readonly class ChosenRevisionResolver implements ValueResolverInterface {

  public function __construct(
    private GraphRevisions $revisions,
  ) {
  }

  /**
   * @return list<\Dpi\Graph\Bridge\Drupal\Revision\RevisionState>
   *   The revision state, or an empty list when the argument type is not RevisionState.
   */
  public function resolve(Request $request, ArgumentMetadata $argument): array {
    if ($argument->getType() !== Bridge\Revision\RevisionState::class || $argument->isVariadic()) {
      return [];
    }

    return [$this->revisions->fromQuery($request->query->all()[GraphRevisions::QUERY] ?? NULL)];
  }

}
