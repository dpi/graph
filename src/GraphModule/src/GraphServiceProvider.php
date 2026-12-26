<?php

declare(strict_types=1);

namespace Drupal\graph;

use Dpi\Graph\Adapter;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Drupal\Core\Config\BootstrapConfigStorageFactory;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderInterface;
use Drupal\Core\Site\Settings;
use Drupal\graph\Settings\GraphNamespaces;
use Drupal\graph\Ui\GraphUiPass;
use Drupal\graph\Ui\Redirect\GraphNodeRedirectInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder as SymfonyContainerBuilder;

/**
 * Registers the graph store and one adapter per connection.
 *
 * The connections come from the graph.connections, graph.default and graph.namespaces container parameters, or from
 * $settings['graph'] in settings.php, and from GRAPH_URL. These settings are read from the bootstrap config storage as
 * the container is built, and built into the container as parameters:
 * - the default connection.
 * - the namespace of each connection.
 * - whether the UI is enabled.
 * - the features of each graph.
 * - the source settings of each graph.
 *
 * Saving any of these settings rebuilds the container (GraphConnectionsSubscriber).
 *
 * DrupalServiceRegistrar registers the dpi/graph-drupal services, in register(). GraphUiPass registers the UI, only
 * when the UI is enabled.
 *
 * The connections and the locators are registered in a compiler pass, not in register(). The register() method of a
 * module runs before the site services.yml is loaded, and services.yml can override the settings. The tags added by
 * autoconfigure only exist once the container compiles.
 *
 * @internal
 */
final class GraphServiceProvider implements ServiceProviderInterface, CompilerPassInterface {

  public function register(ContainerBuilder $container): void {
    DependencyInjection\GraphServiceRegistrar::autoconfigure($container);
    $container->registerForAutoconfiguration(GraphNodeRedirectInterface::class)->addTag(GraphNodeRedirectInterface::TAG);
    // Runs after the Symfony ResolveInstanceofConditionalsPass, which adds the autoconfigured tags.
    $container->addCompilerPass($this);
    // The UI, when enabled. The UI services are registered before the core passes collect tagged services and hooks,
    // and before Pinto collects theme objects (priority 0). The UI hooks are registered after the core
    // HookCollectorPass collects the hooks.
    $container->addCompilerPass(GraphUiPass::services(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    $container->addCompilerPass(GraphUiPass::hooks(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    // The bridge services, and the listeners that find what the entity source loads, as enabled for the namespace of
    // each graph.
    Bridge\DependencyInjection\DrupalServiceRegistrar::register($container, self::graphNamespaces());
  }

  public function process(SymfonyContainerBuilder $container): void {
    $settings = Settings::get('graph');
    if (\is_array($settings)) {
      $container->setParameter('graph.connections', \is_array($settings['connections'] ?? NULL) ? $settings['connections'] : []);
      $container->setParameter('graph.default', \is_string($settings['default'] ?? NULL) ? $settings['default'] : NULL);
      $container->setParameter('graph.namespaces', \is_array($settings['namespaces'] ?? NULL) ? $settings['namespaces'] : []);
    }

    $connections = $container->hasParameter('graph.connections') ? $container->getParameter('graph.connections') : [];
    $connections = \is_array($connections) ? \array_filter($connections, 'is_string') : [];
    $url = \getenv('GRAPH_URL');
    if (\is_string($url) && $url !== '') {
      $connections = ['env' => $url] + $connections;
    }
    $connections += ['drupal' => 'drupal://default'];

    $default = $container->hasParameter('graph.default') ? $container->getParameter('graph.default') : NULL;
    $default = \is_string($default) && $default !== '' ? $default : NULL;
    $setByParameter = $default !== NULL;
    // The choice on the Settings page, when the code sets no default. Otherwise, the connection and namespace of the
    // default graph. A choice that no longer exists is ignored.
    $storeNamespace = NULL;
    if (!$setByParameter) {
      $fromConfig = self::fromConfig('default-connection');
      $default = \is_string($fromConfig) && $fromConfig !== '' && isset($connections[$fromConfig]) ? $fromConfig : NULL;
      $defaultGraph = $default === NULL ? self::defaultGraph() : NULL;
      if ($defaultGraph !== NULL && isset($connections[$defaultGraph['connection']])) {
        ['connection' => $default, 'namespace' => $storeNamespace] = $defaultGraph;
      }
    }

    // The resolved connections, for the Connections page: names and schemes only, never the DSNs.
    $container->setParameter('graph.connection_schemes', \array_map(self::scheme(...), $connections));
    $container->setParameter('graph.dsn_namespaces', \array_filter(\array_map(self::dsnNamespace(...), $connections), 'is_string'));
    $container->setParameter('graph.default_connection', $default);
    $container->setParameter('graph.default_set_by_parameter', $setByParameter);

    $namespaces = $container->hasParameter('graph.namespaces') ? $container->getParameter('graph.namespaces') : [];
    $container->setParameter('graph.namespaces', GraphNamespaces::entries($namespaces));

    // The namespace chosen for each connection, for the connections that still exist.
    $chosen = self::fromConfig('connection-namespaces');
    $chosen = \array_filter(
      \is_array($chosen) ? \array_intersect_key($chosen, $connections) : [],
      static fn (mixed $namespace): bool => \is_string($namespace) && $namespace !== '',
    );
    $container->setParameter('graph.connection_namespaces', $chosen);

    DependencyInjection\GraphServiceRegistrar::register($container, $connections, $default, $chosen, $storeNamespace);
  }

  /**
   * Gets a value from graph.settings, as saved on the Settings, Connections or Features page.
   *
   * NULL is returned when there is no config yet, for example while installing.
   */
  public static function fromConfig(string $key): mixed {
    try {
      $config = BootstrapConfigStorageFactory::get()->read('graph.settings');
    }
    catch (\Exception) {
      return NULL;
    }

    return \is_array($config) ? $config[$key] ?? NULL : NULL;
  }

  /**
   * Gets the connection and namespace of the default graph (graph.settings default-graph).
   *
   * NULL is returned when there is no default graph, the graph no longer exists, or there is no config yet, for example
   * while installing.
   *
   * @return array{connection: string, namespace: ?string}|null
   *   The connection name, and the namespace. A NULL namespace means the default namespace of the connection.
   */
  private static function defaultGraph(): ?array {
    $id = self::fromConfig('default-graph');
    if (!\is_string($id) || $id === '') {
      return NULL;
    }
    try {
      $graph = BootstrapConfigStorageFactory::get()->read('graph.graph.' . $id);
    }
    catch (\Exception) {
      return NULL;
    }
    if (!\is_array($graph) || !\is_string($graph['connection'] ?? NULL) || $graph['connection'] === '') {
      return NULL;
    }

    return [
      'connection' => $graph['connection'],
      'namespace' => \is_string($graph['namespace'] ?? NULL) && $graph['namespace'] !== '' ? $graph['namespace'] : NULL,
    ];
  }

  /**
   * Gets the settings of each graph (graph.graph.*).
   *
   * The list is empty when there is no config yet, for example while installing.
   *
   * @phpstan-return list<\Dpi\Graph\Bridge\Drupal\DependencyInjection\NamespaceSettings>
   */
  private static function graphNamespaces(): array {
    try {
      $storage = BootstrapConfigStorageFactory::get();
      $graphs = $storage->readMultiple($storage->listAll('graph.graph.'));
    }
    catch (\Exception) {
      return [];
    }

    // A graph uses the default settings of each source that the graph has no settings for.
    $defaultSettings = self::fromConfig('source-settings');
    $defaultSettings = \is_array($defaultSettings) ? $defaultSettings : [];

    $namespaces = [];
    foreach ($graphs as $graph) {
      if (\is_string($graph['connection'] ?? NULL) && $graph['connection'] !== '') {
        $namespaces[] = new Bridge\DependencyInjection\NamespaceSettings(
          connection: $graph['connection'],
          namespace: \is_string($graph['namespace'] ?? NULL) && $graph['namespace'] !== '' ? $graph['namespace'] : NULL,
          listeners: \is_array($graph['listeners'] ?? NULL) ? \array_filter($graph['listeners'], 'is_string') |> \array_values(...) : [],
          entities: Bridge\Source\EntitySettings::fromArray(\is_array($graph['entities'] ?? NULL) ? $graph['entities'] : []),
          sources: \array_filter((\is_array($graph['source-settings'] ?? NULL) ? $graph['source-settings'] : []) + $defaultSettings, 'is_array'),
        );
      }
    }

    return $namespaces;
  }

  /**
   * Gets the scheme of a DSN, e.g. falkordb.
   *
   * An empty string is returned when the string is not a DSN.
   */
  private static function scheme(string $dsn): string {
    try {
      return (new Adapter\Factory\Dsn($dsn))->getScheme();
    }
    catch (\InvalidArgumentException) {
      return '';
    }
  }

  /**
   * Gets the namespace set in a DSN (?namespace=).
   *
   * NULL is returned when the DSN sets no namespace, or the string is not a DSN.
   */
  private static function dsnNamespace(string $dsn): ?string {
    try {
      $namespace = (new Adapter\Factory\Dsn($dsn))->getOption(Adapter\Factory\GraphAdapterFactory::NAMESPACE_OPTION);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    return \is_string($namespace) && $namespace !== '' ? $namespace : NULL;
  }

}
