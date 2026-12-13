<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Dpi\Graph\Adapter;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Source;
use Drupal\Core\Config\MemoryStorage;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Site\Settings;
use Drupal\graph\GraphServiceProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\Definition;
use function Safe\putenv;

/**
 * Tests where the connections come from, and the autoconfigure tags.
 *
 * The connections come from settings.php, else the container parameters. The sources and adapter factories get
 * autoconfigure tags.
 */
#[CoversClass(GraphServiceProvider::class)]
#[Group('graph')]
final class GraphServiceProviderTest extends UnitTestCase {

  protected function setUp(): void {
    parent::setUp();
    putenv('GRAPH_URL');
  }

  /**
   * The connections come from the container parameters.
   */
  public function testParameters(): void {
    new Settings([]);
    $container = $this->alter([
      'graph.connections' => ['falkordb' => 'falkordb://falkordb:6379/drupal', 'sqlite' => 'sqlite:///%app.root%/graph.db'],
      'graph.default' => 'sqlite',
    ]);

    self::assertSame(['falkordb', 'sqlite', 'drupal'], $this->connectionNames($container));
    self::assertSame('sqlite', $this->defaultConnection($container));
    self::assertSame(['falkordb' => 'falkordb', 'sqlite' => 'sqlite', 'drupal' => 'drupal'], $container->getParameter('graph.connection_schemes'));
  }

  /**
   * Tests that the choice on the Connections page is built in without graph.default, and ignored with graph.default.
   */
  public function testConfiguredDefault(): void {
    $storage = new MemoryStorage();
    $storage->write('graph.settings', ['default-connection' => 'sqlite']);
    new Settings(['bootstrap_config_storage' => static fn (): MemoryStorage => $storage]);
    $connections = ['falkordb' => 'falkordb://falkordb:6379/drupal', 'sqlite' => 'sqlite:///graph.db'];

    $container = $this->alter(['graph.connections' => $connections]);
    self::assertSame('sqlite', $this->defaultConnection($container));
    self::assertFalse($container->getParameter('graph.default_set_by_parameter'));

    $container = $this->alter(['graph.connections' => $connections, 'graph.default' => 'falkordb']);
    self::assertSame('falkordb', $this->defaultConnection($container));
    self::assertTrue($container->getParameter('graph.default_set_by_parameter'));

    // A chosen connection that no longer exists falls back to the first connection.
    $storage->write('graph.settings', ['default-connection' => 'neo4j']);
    self::assertNull($this->defaultConnection($this->alter(['graph.connections' => $connections])));
  }

  /**
   * Tests the default graph.
   *
   * Without a chosen connection, the connection of the default graph is the default, and the namespace of the default
   * graph is the store namespace. A chosen connection or graph.default is the default instead. When the default graph,
   * or the graph connection, no longer exists, the first connection is used.
   */
  public function testDefaultGraph(): void {
    $storage = new MemoryStorage();
    $storage->write('graph.settings', ['default-graph' => 'site', 'connection-namespaces' => ['sqlite' => 'staging']]);
    $storage->write('graph.graph.site', ['id' => 'site', 'connection' => 'sqlite', 'namespace' => 'preview']);
    new Settings(['bootstrap_config_storage' => static fn (): MemoryStorage => $storage]);
    $connections = ['falkordb' => 'falkordb://falkordb:6379/drupal', 'sqlite' => 'sqlite:///graph.db'];

    $container = $this->alter(['graph.connections' => $connections]);
    self::assertSame('sqlite', $this->defaultConnection($container));
    self::assertSame('preview', $this->storeNamespace($container));
    // The connection adapter stays in the chosen namespace of the connection.
    self::assertSame('staging', $this->namespaceOf($container, 'sqlite'));

    // The graph is in the default namespace of the connection. The store is the connection adapter, in the chosen
    // namespace.
    $storage->write('graph.graph.site', ['id' => 'site', 'connection' => 'sqlite', 'namespace' => NULL]);
    $container = $this->alter(['graph.connections' => $connections]);
    self::assertSame('sqlite', $this->defaultConnection($container));
    self::assertNull($this->storeNamespace($container));

    $container = $this->alter(['graph.connections' => $connections, 'graph.default' => 'falkordb']);
    self::assertSame('falkordb', $this->defaultConnection($container));
    self::assertNull($this->storeNamespace($container));

    $storage->write('graph.settings', ['default-graph' => 'site', 'default-connection' => 'drupal']);
    self::assertSame('drupal', $this->defaultConnection($this->alter(['graph.connections' => $connections])));

    $storage->write('graph.settings', ['default-graph' => 'site']);
    $storage->write('graph.graph.site', ['id' => 'site', 'connection' => 'neo4j']);
    self::assertNull($this->defaultConnection($this->alter(['graph.connections' => $connections])));
    $storage->write('graph.settings', ['default-graph' => 'gone']);
    self::assertNull($this->defaultConnection($this->alter(['graph.connections' => $connections])));
  }

  /**
   * The settings replace the parameters.
   */
  public function testSettings(): void {
    new Settings(['graph' => ['connections' => ['neo4j' => 'bolt://neo4j:7687']]]);
    $container = $this->alter([
      'graph.connections' => ['falkordb' => 'falkordb://falkordb:6379/drupal'],
      'graph.default' => 'falkordb',
      'graph.namespaces' => [['connection' => 'falkordb', 'namespace' => 'staging']],
    ]);

    self::assertSame(['neo4j', 'drupal'], $this->connectionNames($container));
    self::assertNull($this->defaultConnection($container));
    self::assertSame(['neo4j' => 'bolt://neo4j:7687'], $container->getParameter('graph.connections'));
    self::assertSame([], $container->getParameter('graph.namespaces'));

    new Settings(['graph' => ['connections' => ['neo4j' => 'bolt://neo4j:7687'], 'namespaces' => [['connection' => 'neo4j', 'namespace' => 'staging']]]]);
    self::assertSame([['connection' => 'neo4j', 'namespace' => 'staging']], $this->alter(['graph.namespaces' => [['connection' => 'falkordb', 'namespace' => 'staging']]])->getParameter('graph.namespaces'));
  }

  /**
   * Tests the namespaces graph.namespaces defines, for the Connections page.
   *
   * Each entry is a connection and a namespace. The result is empty when the parameter is not set, and entries without
   * both are skipped.
   */
  public function testDefinedNamespaces(): void {
    new Settings([]);

    self::assertSame([], $this->alter([])->getParameter('graph.namespaces'));
    self::assertSame([['connection' => 'falkordb', 'namespace' => 'staging']], $this->alter([
      'graph.namespaces' => [
        ['connection' => 'falkordb', 'namespace' => 'staging'],
        'falkordb:staging',
        ['connection' => 'falkordb'],
        ['connection' => '', 'namespace' => 'staging'],
      ],
    ])->getParameter('graph.namespaces'));
  }

  /**
   * Tests that the namespace chosen for each connection on the Connections page is built into the adapter service.
   *
   * A namespace of a connection that no longer exists, or an empty namespace, is skipped. Whether the adapter accepts
   * the namespace is checked when the namespace is chosen.
   */
  public function testChosenNamespaces(): void {
    $storage = new MemoryStorage();
    $storage->write('graph.settings', ['connection-namespaces' => ['sqlite' => 'staging', 'falkordb' => 'Any-Graph', 'neo4j' => 'gone', 'drupal' => '']]);
    new Settings(['bootstrap_config_storage' => static fn (): MemoryStorage => $storage]);

    $container = $this->alter(['graph.connections' => ['falkordb' => 'falkordb://falkordb:6379/drupal', 'sqlite' => 'sqlite:///graph.db']]);
    self::assertSame(['sqlite' => 'staging', 'falkordb' => 'Any-Graph'], $container->getParameter('graph.connection_namespaces'));
    self::assertSame(['falkordb' => 'Any-Graph', 'sqlite' => 'staging', 'drupal' => NULL], \array_map(
      fn (string $name): mixed => $this->namespaceOf($container, $name),
      ['falkordb' => 'falkordb', 'sqlite' => 'sqlite', 'drupal' => 'drupal'],
    ));

    $storage->write('graph.settings', []);
    self::assertNull($this->namespaceOf($this->alter(['graph.connections' => ['sqlite' => 'sqlite:///graph.db']]), 'sqlite'));
  }

  /**
   * Nothing is configured.
   */
  public function testNothingConfigured(): void {
    new Settings([]);
    $container = $this->alter([]);

    self::assertSame(['drupal'], $this->connectionNames($container));
  }

  /**
   * GRAPH_URL goes first.
   */
  public function testGraphUrl(): void {
    new Settings([]);
    putenv('GRAPH_URL=falkordb://falkordb:6379/env');
    try {
      $container = $this->alter(['graph.connections' => ['sqlite' => 'sqlite:///graph.db']]);
    }
    finally {
      putenv('GRAPH_URL');
    }

    self::assertSame(['env', 'sqlite', 'drupal'], $this->connectionNames($container));
  }

  /**
   * Tests that an autoconfigured source or adapter factory is tagged, so the service is in the locator.
   *
   * A service that is not autoconfigured is not tagged.
   */
  public function testAutoconfigure(): void {
    new Settings([]);
    $container = $this->alter([], [
      'files' => (new Definition(Source\FileSystem\FileSystemSource::class))->setAutoconfigured(TRUE),
      'json' => (new Definition(Source\File\FileSource::class))->setAutoconfigured(FALSE),
      'factory' => (new Definition(Bridge\Adapter\DrupalAdapterFactory::class))->setAutoconfigured(TRUE),
    ]);

    $sources = $container->getDefinition(DependencyInjection\GraphServiceRegistrar::SOURCES)->getArgument(0);
    self::assertIsArray($sources);
    self::assertArrayHasKey('filesystem', $sources);
    self::assertArrayNotHasKey('json', $sources);
    self::assertTrue($container->getDefinition('factory')->hasTag(DependencyInjection\GraphServiceRegistrar::ADAPTER_FACTORY_TAG));
  }

  /**
   * Builds a container with the given parameters and services.
   *
   * The container is processed by GraphServiceProvider and by the Symfony pass that applies autoconfiguration.
   *
   * @param array<string, array<mixed>|string|null> $parameters
   *   Container parameters, keyed by name.
   * @param array<string, \Symfony\Component\DependencyInjection\Definition> $services
   *   Service definitions, keyed by id.
   */
  private function alter(array $parameters, array $services = []): ContainerBuilder {
    $container = new ContainerBuilder();
    foreach ($parameters as $name => $value) {
      $container->setParameter($name, $value);
    }
    $provider = new GraphServiceProvider();
    $provider->register($container);
    $container->addDefinitions($services);
    (new ResolveInstanceofConditionalsPass())->process($container);
    $provider->process($container);
    return $container;
  }

  /**
   * Gets the connections in the adapter locator.
   *
   * @return list<string>
   *   The connection names, in order.
   */
  private function connectionNames(ContainerBuilder $container): array {
    $locator = $container->getDefinition(DependencyInjection\GraphServiceRegistrar::ADAPTERS)->getArgument(0);
    self::assertIsArray($locator);
    return \array_map(\strval(...), \array_keys($locator));
  }

  /**
   * Gets the namespace the adapter of a connection is built in, or NULL for none.
   */
  private function namespaceOf(ContainerBuilder $container, string $name): mixed {
    $definition = $container->getDefinition('graph.connection.' . $name);
    $factory = $definition->getFactory();
    return \is_array($factory) && $factory[1] === 'withNamespace' ? $definition->getArgument(0) : NULL;
  }

  /**
   * Gets the default connection built into the GraphAdapterInterface factory.
   */
  private function defaultConnection(ContainerBuilder $container): mixed {
    $definition = $container->getDefinition(Adapter\GraphAdapterInterface::class);
    $factory = $definition->getFactory();
    // In the namespace given for the store: the adapter of the default connection, in the namespace.
    if (\is_array($factory) && $factory[0] instanceof Definition) {
      $definition = $factory[0];
    }
    self::assertSame($container->getParameter('graph.default_connection'), $definition->getArgument(0));
    return $container->getParameter('graph.default_connection');
  }

  /**
   * Gets the namespace GraphAdapterInterface is built in, in place of the default connection namespace, or NULL for
   * none.
   */
  private function storeNamespace(ContainerBuilder $container): mixed {
    $definition = $container->getDefinition(Adapter\GraphAdapterInterface::class);
    $factory = $definition->getFactory();
    return \is_array($factory) && $factory[1] === 'withNamespace' ? $definition->getArgument(0) : NULL;
  }

}
