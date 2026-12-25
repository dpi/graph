<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Adapter;
use Dpi\Graph\DependencyInjection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Lists the graph connections and the adapters a connection could use.
 *
 * The connections are listed by name and DSN scheme, for the Connections page. The connections are read when the
 * container is built (GraphServiceProvider).
 *
 * Only the connection names, the DSN schemes and the namespaces set in a DSN are stored here. A DSN is never stored, as
 * a DSN may contain credentials.
 */
final readonly class GraphConnections {

  /**
   * @param iterable<\Dpi\Graph\Adapter\Factory\GraphAdapterFactoryInterface> $factories
   *   The adapter factories, tagged graph.adapter_factory.
   * @param array<string, string> $schemes
   *   The DSN scheme of each connection, keyed by connection name, in the order registered.
   * @param array<string, string> $dsnNamespaces
   *   The namespace set in the DSN (?namespace=), keyed by connection name. Only connections with a DSN namespace are
   *   listed.
   */
  public function __construct(
    #[AutowireIterator(DependencyInjection\GraphServiceRegistrar::ADAPTER_FACTORY_TAG)]
    private iterable $factories,
    #[Autowire(param: 'graph.connection_schemes')]
    private array $schemes,
    #[Autowire(param: 'graph.dsn_namespaces')]
    private array $dsnNamespaces = [],
  ) {
  }

  /**
   * @return list<string>
   *   The connection names, in the order registered.
   */
  public function names(): array {
    return \array_map(\strval(...), \array_keys($this->schemes));
  }

  /**
   * Gets a connection by name, or NULL when there is no such connection.
   */
  public function get(string $name): ?GraphConnection {
    return isset($this->schemes[$name]) ? GraphConnection::of($name, $this->schemes[$name]) : NULL;
  }

  /**
   * Gets the DSN scheme of a connection, e.g. falkordb.
   *
   * An empty string is returned when there is no such connection.
   */
  public function scheme(string $name): string {
    return $this->schemes[$name] ?? '';
  }

  /**
   * Gets the namespace set in the DSN of a connection (?namespace=).
   *
   * NULL is returned when the DSN sets no namespace.
   */
  public function dsnNamespace(string $name): ?string {
    return $this->dsnNamespaces[$name] ?? NULL;
  }

  /**
   * Gets every adapter a connection could use.
   *
   * A factory without an AsGraphAdapter attribute is labelled by the factory class.
   *
   * @return array<string, \Dpi\Graph\Adapter\Factory\AsGraphAdapter>
   *   The adapters, keyed by factory class.
   */
  public function adapterTypes(): array {
    $types = [];
    foreach ($this->factories as $factory) {
      $types[$factory::class] = Adapter\Factory\AsGraphAdapter::of($factory) ?? new Adapter\Factory\AsGraphAdapter($factory::class, [], '');
    }
    \uasort($types, static fn (Adapter\Factory\AsGraphAdapter $a, Adapter\Factory\AsGraphAdapter $b): int => \strnatcasecmp($a->label, $b->label));

    return $types;
  }

  /**
   * Gets the adapter that matches the DSN scheme of a connection.
   *
   * NULL is returned when no adapter matches.
   */
  public function adapterType(string $name): ?Adapter\Factory\AsGraphAdapter {
    $scheme = $this->scheme($name);

    return \array_find($this->adapterTypes(), static fn (Adapter\Factory\AsGraphAdapter $type): bool => \in_array($scheme, $type->schemes, TRUE));
  }

}
