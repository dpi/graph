<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Plugin\Menu\LocalAction;

use Drupal\Core\DependencyInjection\AutowiredInstanceTrait;
use Drupal\Core\Menu\LocalActionWithDestination;
use Drupal\Core\Routing\RedirectDestinationInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The Edit graph action of the File audit page.
 *
 * The action links to the edit form of the audited graph, or to the Graphs page when there is no audited graph. The
 * link has a destination back to the File audit page.
 *
 * AuditfilesServiceProvider builds the action URL into the container (URL) with the audited graph store, so the
 * action reads no config. Choosing another graph rebuilds the container, but the rendered action stays in the render
 * cache. So the action has the cache tags of the config that the URL is built from.
 *
 * @internal
 */
final class AuditedGraphLocalAction extends LocalActionWithDestination {

  use AutowiredInstanceTrait;

  /**
   * The service id of the action URL.
   */
  public const URL = 'auditfiles.audited_graph_url';

  /**
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Routing\RouteProviderInterface $route_provider
   *   The route provider.
   * @param \Drupal\Core\Routing\RedirectDestinationInterface $redirect_destination
   *   The redirect destination.
   * @param \Drupal\Core\Url $url
   *   The action URL, as built into the container.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    RouteProviderInterface $route_provider,
    RedirectDestinationInterface $redirect_destination,
    #[Autowire(service: self::URL)]
    protected readonly Url $url,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $route_provider, $redirect_destination);
  }

  /**
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return static::createInstanceAutowired($container, $configuration, $plugin_id, $plugin_definition);
  }

  public function getRouteName(): string {
    return $this->url->getRouteName();
  }

  /**
   * @return array<string, mixed>
   *   The route parameters. The parameters have the audited graph id when there is an audited graph.
   */
  public function getRouteParameters(RouteMatchInterface $route_match): array {
    return $this->url->getRouteParameters();
  }

  /**
   * @return list<string>
   *   The cache tags of the config that the action URL is built from. The config is the audited graph setting, the
   *   default graph setting, and the graphs.
   */
  public function getCacheTags(): array {
    return [...parent::getCacheTags(), 'config:auditfiles.settings', 'config:graph.settings', 'config:graph_list'];
  }

}
