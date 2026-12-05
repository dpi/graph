<?php

declare(strict_types=1);

namespace Drupal\graph\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\graph\Settings\PropsSuggestions;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

/**
 * Returns suggestions for the text typed in a GraphProps field.
 *
 * The text comes from `?q=`. The response is `{"options": [...]}`, with Tom Select options (PropsSuggestions).
 *
 * @internal
 */
final class PropsSuggestionsController implements ContainerInjectionInterface {

  public function __construct(
    private readonly PropsSuggestions $suggestions,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  public function suggestions(#[MapQueryParameter] string $q = ''): JsonResponse {
    return new JsonResponse(['options' => $this->suggestions->suggest($q)]);
  }

}
