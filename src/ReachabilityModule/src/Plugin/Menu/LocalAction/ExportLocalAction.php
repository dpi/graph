<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Menu\LocalAction;

use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Menu\LocalActionDefault;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\reachability\Report\UrlFilter;
use Drupal\reachability\Routing\UrlFilterValueResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The Export action of a report page (ExportLocalActions).
 *
 * The action link has the filter of the page (UrlFilter), so the export has the same URLs that the page lists.
 *
 * @internal
 */
final class ExportLocalAction extends LocalActionDefault {

  use AutowiredInstanceTrait;

  /**
   * The start of the HTML id of each action link. The export format id follows, such as `csv`.
   */
  private const string ID_PREFIX = 'reachability-export-';

  /**
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    RouteProviderInterface $route_provider,
    protected readonly RequestStack $requestStack,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $route_provider);
  }

  /**
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return static::createInstanceAutowired($container, $configuration, $plugin_id, $plugin_definition);
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function getOptions(RouteMatchInterface $route_match): array {
    $options = parent::getOptions($route_match);
    $filter = UrlFilter::fromQuery($this->requestStack->getCurrentRequest()?->query->all() ?? []);
    $query = \is_array($options['query'] ?? NULL) ? $options['query'] : [];
    if (!$filter->isEmpty()) {
      $options['query'] = $filter->query() + $query;
    }
    // A list of the filter form loads the filtered page with htmx, and replaces only the page canvas. An admin theme
    // can show the actions outside the page canvas. So htmx also replaces each action link, which is found by the id.
    $format = $this->getRouteParameters($route_match)['format'] ?? NULL;
    if (\is_string($format)) {
      $options['attributes']['id'] = self::ID_PREFIX . $format;
      if ($this->requestStack->getCurrentRequest()?->headers->has(UrlFilterValueResolver::HTMX_HEADER) === TRUE) {
        $options['attributes']['data-hx-swap-oob'] = 'true';
      }
    }

    return $options;
  }

  public function getCacheContexts(): array {
    return [...parent::getCacheContexts(), 'headers:' . UrlFilterValueResolver::HTMX_HEADER, ...\array_map(static fn(string $key): string => 'url.query_args:' . $key, UrlFilter::KEYS)];
  }

}
