<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Adapter;
use Dpi\Graph\DependencyInjection;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lists the namespaces known for each connection.
 *
 * The Connections page offers these namespaces to choose from. A namespace is known in two ways:
 * - defined by the site, as a connection and a namespace, in the graph.namespaces parameter or on the Connections page
 *   (graph.settings namespaces).
 * - found by the connection adapter, because the namespace contains a graph (GraphAdapterInterface::namespaces()).
 *
 * The adapter decides which namespace names are valid (GraphAdapterInterface::acceptsNamespace()).
 *
 * The namespace chosen for each connection (graph.settings connection-namespaces) is built into the container
 * (GraphServiceProvider). The connection adapter uses the chosen namespace, and so does the store when the connection
 * is the default.
 *
 * The namespace graphs listed here always come from the base adapter of the connection
 * (GraphServiceRegistrar::BASE_ADAPTERS), whatever namespace is chosen. The default namespace is the one the DSN gives:
 * none, the ?namespace= value, or the Drupal table prefix. Any other namespace comes from withNamespace() on the base
 * adapter.
 *
 * @phpstan-type NamespaceEntry array{connection: string, namespace: string}
 */
final readonly class GraphNamespaces {

  /**
   * Sets up the namespaces from the container.
   *
   * @phpstan-param list<NamespaceEntry> $parameter
   * @phpstan-param array<string, string> $chosen
   */
  public function __construct(
    #[Autowire(service: DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS)]
    private DependencyInjection\GraphAdapterLocator $adapters,
    private ConfigFactoryInterface $configFactory,
    #[Autowire(param: 'graph.namespaces')]
    private array $parameter,
    #[Autowire(param: 'graph.connection_namespaces')]
    private array $chosen,
  ) {
  }

  /**
   * Gets the defined namespaces in a parameter or config value.
   *
   * Only entries with both a connection and a namespace are kept.
   *
   * @return list<NamespaceEntry>
   *   The entries, each a connection and a namespace.
   */
  public static function entries(mixed $value): array {
    $entries = [];
    foreach (\is_array($value) ? $value : [] as $entry) {
      $connection = \is_array($entry) ? $entry['connection'] ?? NULL : NULL;
      $namespace = \is_array($entry) ? $entry['namespace'] ?? NULL : NULL;
      if (\is_string($connection) && $connection !== '' && \is_string($namespace) && $namespace !== '') {
        $entries[] = ['connection' => $connection, 'namespace' => $namespace];
      }
    }

    return $entries;
  }

  /**
   * @return list<string>
   *   The namespaces of the connection defined in graph.namespaces.
   */
  public function byParameter(string $connection): array {
    return self::of($this->parameter, $connection);
  }

  /**
   * @return list<string>
   *   The namespaces of the connection defined on the Connections page (graph.settings namespaces).
   */
  public function byConfig(string $connection): array {
    return self::of(self::entries($this->configFactory->get('graph.settings')->get('namespaces')), $connection);
  }

  /**
   * @return list<string>
   *   The namespaces the site defines for the connection, sorted.
   */
  public function defined(string $connection): array {
    $namespaces = \array_unique([...$this->byParameter($connection), ...$this->byConfig($connection)]) |> \array_values(...);
    \sort($namespaces);

    return $namespaces;
  }

  /**
   * Gets the namespaces in which the connection adapter finds a graph.
   *
   * NULL is returned when the adapter cannot be asked, for example when the server is down.
   *
   * @return list<string>|null
   *   The namespaces, sorted.
   */
  public function stored(string $connection): ?array {
    try {
      return $this->adapters->get($connection)->namespaces();
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Checks whether the connection adapter accepts the namespace.
   *
   * NULL is returned when the adapter cannot be built to ask, for example when the server is down.
   */
  public function accepts(string $connection, string $namespace): ?bool {
    try {
      $adapter = $this->adapters->get($connection);
    }
    catch (\Throwable) {
      return NULL;
    }

    return $adapter->acceptsNamespace($namespace);
  }

  /**
   * Gets the adapter for a namespace of a connection.
   *
   * A NULL namespace means the default namespace of the connection.
   *
   * @throws \InvalidArgumentException
   *   When the connection adapter does not accept the namespace.
   */
  public function adapter(string $connection, ?string $namespace): Adapter\GraphAdapterInterface {
    $base = $this->adapters->get($connection);

    return $namespace === NULL ? $base : $base->withNamespace($namespace);
  }

  /**
   * Counts the nodes and edges in a namespace of a connection.
   *
   * A NULL namespace means the default namespace. Both counts are already made when the counts are returned. NULL is
   * returned when the namespace cannot be asked.
   */
  public function counts(string $connection, ?string $namespace): ?Adapter\GraphCounts {
    try {
      $counts = $this->adapter($connection, $namespace)->counts();
      // Count here, so a failure is caught here.
      $counts->nodes();
      $counts->edges();
      return $counts;
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Defines a namespace of a connection on the Connections page (graph.settings namespaces).
   *
   * A namespace that is already defined is not added again.
   */
  public function addDefined(string $connection, string $namespace): void {
    $config = $this->configFactory->getEditable('graph.settings');
    $entries = self::entries($config->get('namespaces'));
    $entry = ['connection' => $connection, 'namespace' => $namespace];
    if (!\in_array($entry, $entries, TRUE)) {
      $config->set('namespaces', [...$entries, $entry])->save();
    }
  }

  /**
   * Removes a namespace of a connection from the Connections page.
   *
   * A namespace defined in graph.namespaces stays defined.
   */
  public function removeDefined(string $connection, string $namespace): void {
    $config = $this->configFactory->getEditable('graph.settings');
    $entries = self::entries($config->get('namespaces'));
    $kept = \array_filter($entries, static fn (array $entry): bool => $entry !== ['connection' => $connection, 'namespace' => $namespace]) |> \array_values(...);
    if ($kept !== $entries) {
      $config->set('namespaces', $kept)->save();
    }
  }

  /**
   * Gets the namespace chosen for the connection, as built into the container.
   *
   * NULL means the default namespace.
   */
  public function chosen(string $connection): ?string {
    return $this->chosen[$connection] ?? NULL;
  }

  /**
   * Gets the namespaces of a connection from the defined namespaces.
   *
   * @phpstan-param list<NamespaceEntry> $entries
   *
   * @return list<string>
   *   The namespaces of the connection, without duplicates, in order.
   */
  private static function of(array $entries, string $connection): array {
    $namespaces = [];
    foreach ($entries as $entry) {
      if ($entry['connection'] === $connection) {
        $namespaces[] = $entry['namespace'];
      }
    }

    return \array_unique($namespaces) |> \array_values(...);
  }

}
