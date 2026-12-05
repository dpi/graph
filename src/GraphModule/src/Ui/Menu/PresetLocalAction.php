<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Menu;

use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Menu\LocalActionDefault;
use Drupal\Core\Routing\RedirectDestinationInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\ParamConverter\PresetConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Edit preset action on the Graph tab of a graph node.
 *
 * The action links to where the preset of the page is edited (Preset::$editUrl), such as the edit form of a saved
 * preset. After saving, the form returns to the page (`?destination=`). The link is shown only to users who can open
 * the edit page. A preset without an edit URL, such as the defaults, has no link.
 *
 * @internal
 */
final class PresetLocalAction extends LocalActionDefault {

  use AutowiredInstanceTrait;

  /**
   * A route that does not exist, for a preset without an edit URL.
   *
   * The access check of a route that does not exist forbids the link.
   */
  public const NO_ROUTE = 'graph.preset_local_action.none';

  /**
   * Sets up the local action from the page route.
   *
   * $routeMatch is the route of the page, which contains the preset. $redirectDestination returns to the page.
   *
   * @phpstan-param array<string, mixed> $configuration
   * @phpstan-param string $plugin_id
   * @phpstan-param array<string, mixed> $plugin_definition
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    RouteProviderInterface $route_provider,
    protected readonly RouteMatchInterface $routeMatch,
    protected readonly RedirectDestinationInterface $redirectDestination,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $route_provider);
  }

  /**
   * @phpstan-param array<string, mixed> $configuration
   * @phpstan-param string $plugin_id
   * @phpstan-param array<string, mixed> $plugin_definition
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return static::createInstanceAutowired($container, $configuration, $plugin_id, $plugin_definition);
  }

  public function getRouteName(): string {
    $url = $this->editUrl();

    return $url !== NULL && $url->isRouted() ? $url->getRouteName() : self::NO_ROUTE;
  }

  /**
   * @return array<string, mixed>
   *   The parameters of the URL route.
   */
  public function getRouteParameters(RouteMatchInterface $route_match): array {
    $url = $this->editUrl();

    return $url !== NULL && $url->isRouted() ? $url->getRouteParameters() : [];
  }

  /**
   * @return array<string, mixed>
   *   The URL options, with the page as the destination.
   */
  public function getOptions(RouteMatchInterface $route_match): array {
    $options = $this->editUrl()?->getOptions() ?? [];
    $query = \is_array($options['query'] ?? NULL) ? $options['query'] : [];
    $options['query'] = $this->redirectDestination->getAsArray() + $query;

    return $options;
  }

  /**
   * @return list<string>
   *   The cache tags. The preset of the page can change when any preset changes.
   */
  public function getCacheTags(): array {
    return [...parent::getCacheTags(), 'config:graph_preset_list'];
  }

  /**
   * @return list<string>
   *   The cache contexts. The destination contains the page query.
   */
  public function getCacheContexts(): array {
    return [...parent::getCacheContexts(), 'url.query_args'];
  }

  /**
   * Gets the edit URL of the page preset.
   *
   * NULL is returned when the preset has no edit URL, or the page has no preset.
   */
  private function editUrl(): ?Url {
    $preset = $this->routeMatch->getParameter(PresetConverter::PARAMETER);

    return $preset instanceof Preset ? $preset->editUrl : NULL;
  }

}
