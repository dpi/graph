<?php

declare(strict_types=1);

namespace Drupal\reachability\Plugin\Menu\LocalAction;

use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Menu\LocalActionDefault;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\reachability\Report\UrlFilter;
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

    return $options;
  }

  public function getCacheContexts(): array {
    return [...parent::getCacheContexts(), 'url.query_args:' . UrlFilter::HOST, 'url.query_args:' . UrlFilter::SEARCH, 'url.query_args:' . UrlFilter::STATUS];
  }

}
