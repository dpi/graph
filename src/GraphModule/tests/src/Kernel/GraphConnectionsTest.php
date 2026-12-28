<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Form\FormState;
use Drupal\graph\Command\GraphDefaultConnectionCommand;
use Drupal\graph\Controller\GraphConnectionsController;
use Drupal\graph\Entity\Graph;
use Drupal\graph\EventSubscriber\GraphConnectionsSubscriber;
use Drupal\graph\Form\GraphNamespacesForm;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\Neo4jAdapterTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the Connections page, the default connection, and the namespaces.
 *
 * The tests cover:
 * - the connections and adapters the page lists.
 * - the default connection. The connection of the default graph is used, unless the Settings page chooses another. The
 *   default is built into the container, unless graph.default sets the default.
 * - the namespace of each connection, and the Namespaces page of the connection. The page offers the namespaces and the
 *   chosen namespace. The store uses the chosen namespace when the connection is the default.
 */
#[CoversClass(GraphConnections::class)]
#[CoversClass(GraphConnectionsController::class)]
#[CoversClass(GraphSettingsForm::class)]
#[CoversClass(GraphNamespacesForm::class)]
#[CoversClass(GraphConnectionsSubscriber::class)]
#[CoversClass(GraphDefaultConnectionCommand::class)]
#[CoversClass(GraphNamespaces::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphConnectionsTest extends KernelTestBase {

  use Neo4jAdapterTrait;

  private const CONNECTIONS = [
    'neo4j' => 'bolt://neo4j:secret@nowhere.invalid:7687',
    'sqlite' => 'sqlite:///nowhere/graph.db',
  ];

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
    $this->setSetting('graph', ['connections' => self::CONNECTIONS]);
    $this->container->get('kernel')->rebuildContainer();
  }

  /**
   * The connections and adapters are listed.
   */
  public function testList(): void {
    $connections = $this->container->get(GraphConnections::class);

    self::assertSame(['neo4j', 'sqlite', 'drupal'], $connections->names());
    self::assertSame('bolt', $connections->scheme('neo4j'));
    self::assertArrayHasKey(Neo4j\Neo4jAdapterFactory::class, $connections->adapterTypes());
    self::assertArrayHasKey(Bridge\Adapter\DrupalAdapterFactory::class, $connections->adapterTypes());
    self::assertSame('Neo4j', $connections->adapterType('neo4j')?->label);
  }

  /**
   * Tests that the Settings page saves the choice, and the rebuilt container has the choice.
   *
   * Choosing the connection of the default graph, the default, saves no choice.
   */
  public function testChosenDefault(): void {
    self::assertNull($this->container->getParameter('graph.default_connection'));

    $this->submit('sqlite');
    self::assertSame('sqlite', $this->config('graph.settings')->get('default-connection'));
    self::assertTrue($this->containerInvalidated());

    $this->container->get('kernel')->rebuildContainer();
    self::assertSame('sqlite', $this->container->getParameter('graph.default_connection'));

    $this->submit('');
    self::assertNull($this->config('graph.settings')->get('default-connection'));
  }

  /**
   * Tests that the connection of the default graph is the default connection.
   *
   * Without a chosen connection, the connection of the default graph is the default, and the store is in the graph
   * namespace. A connection chosen on the Settings page is the default instead.
   */
  public function testDefaultGraph(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'connections_test'])->save();
    $this->config('graph.settings')->set('default-graph', 'site')->save();
    self::assertTrue($this->containerInvalidated());
    $this->container->get('kernel')->rebuildContainer();
    self::assertSame('drupal', $this->container->getParameter('graph.default_connection'));

    $field = $this->container->get('form_builder')->getForm(GraphSettingsForm::class)['general']['default-connection'];
    self::assertSame("The default graph's: drupal, of Site", (string) $field['#options']['']);
    self::assertSame('', $field['#default_value']);

    $store = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $store);
    self::assertSame('drupal', $store->connection);
    $adapter = $this->adapters()->get('drupal');
    try {
      self::assertNotContains('connections_test', $adapter->namespaces());
      $store->ensureSchema();
      self::assertContains('connections_test', $adapter->namespaces());
    }
    finally {
      $store->drop();
    }

    $this->submit('sqlite');
    $this->container->get('kernel')->rebuildContainer();
    self::assertSame('sqlite', $this->container->getParameter('graph.default_connection'));
  }

  /**
   * The graph.default parameter sets the default connection.
   */
  public function testGraphDefault(): void {
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'default' => 'neo4j']);
    $this->config('graph.settings')->set('default-connection', 'sqlite')->save();
    $this->container->get('kernel')->rebuildContainer();

    self::assertSame('neo4j', $this->container->getParameter('graph.default_connection'));
    self::assertTrue($this->container->getParameter('graph.default_set_by_parameter'));

    // The Settings page does not save another connection.
    self::assertTrue($this->container->get('form_builder')->getForm(GraphSettingsForm::class)['general']['default-connection']['#disabled']);
    $this->submit('drupal');
    self::assertSame('sqlite', $this->config('graph.settings')->get('default-connection'));
  }

  /**
   * Tests that the `graph:default-connection` command chooses the default.
   *
   * The command rejects a connection that does not exist, and saves an existing connection, the same as the page. The
   * rebuilt container has the choice.
   */
  public function testCommandDefault(): void {
    $tester = $this->runCommand('nowhere');
    self::assertSame(Command::INVALID, $tester->getStatusCode());
    self::assertNull($this->config('graph.settings')->get('default-connection'));

    $tester = $this->runCommand('sqlite');
    self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    self::assertSame('sqlite', $this->config('graph.settings')->get('default-connection'));
    self::assertTrue($this->containerInvalidated());

    $this->container->get('kernel')->rebuildContainer();
    self::assertSame('sqlite', $this->container->getParameter('graph.default_connection'));
  }

  /**
   * Tests that with graph.default set, the choice is saved, but the command warns that the choice has no effect, and
   * fails.
   */
  public function testCommandDefaultOverridden(): void {
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'default' => 'neo4j']);
    $this->container->get('kernel')->rebuildContainer();

    $tester = $this->runCommand('sqlite');
    self::assertSame(Command::FAILURE, $tester->getStatusCode());
    self::assertStringContainsString('graph.default', $tester->getDisplay());
    self::assertStringContainsString('neo4j', $tester->getDisplay());
    self::assertSame('sqlite', $this->config('graph.settings')->get('default-connection'));

    $this->container->get('kernel')->rebuildContainer();
    self::assertSame('neo4j', $this->container->getParameter('graph.default_connection'));
  }

  /**
   * Tests that the namespace chosen for the default connection is the store namespace once the container is rebuilt.
   *
   * The connection adapter in the locator stays in the default namespace of the connection.
   */
  public function testChosenNamespace(): void {
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'namespaces' => [['connection' => 'drupal', 'namespace' => 'connections_test']]]);
    $this->defaultDrupal();

    $this->submitNamespace('drupal', 'connections_test');
    self::assertSame(['drupal' => 'connections_test'], $this->config('graph.settings')->get('connection-namespaces'));
    self::assertTrue($this->containerInvalidated());

    $this->container->get('kernel')->rebuildContainer();
    self::assertSame(['drupal' => 'connections_test'], $this->container->getParameter('graph.connection_namespaces'));
    self::assertSame('connections_test', $this->container->get(GraphNamespaces::class)->chosen('drupal'));

    $store = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $store);
    $adapter = $this->adapters()->get('drupal');
    try {
      self::assertNotContains('connections_test', $adapter->namespaces());
      $store->ensureSchema();
      self::assertContains('connections_test', $adapter->namespaces());
    }
    finally {
      $store->drop();
    }

    // Back to the default namespace of the connection.
    $this->submitNamespace('drupal', NULL);
    self::assertSame([], $this->config('graph.settings')->get('connection-namespaces'));
  }

  /**
   * Tests the defined namespaces of each connection.
   *
   * The namespaces from graph.namespaces come first, then the namespaces defined on the page (graph.settings
   * namespaces).
   */
  public function testDefinedNamespaces(): void {
    $this->config('graph.settings')->set('namespaces', [
      ['connection' => 'neo4j', 'namespace' => 'Pre-view'],
      ['connection' => 'sqlite', 'namespace' => 'staging'],
    ])->save();
    $this->setSetting('graph', [
      'connections' => self::CONNECTIONS,
      'namespaces' => [
        ['connection' => 'sqlite', 'namespace' => 'archive'],
        ['connection' => 'sqlite', 'namespace' => 'zz'],
      ],
    ]);
    $this->container->get('kernel')->rebuildContainer();

    $namespaces = $this->container->get(GraphNamespaces::class);
    self::assertSame(['archive', 'zz'], $namespaces->byParameter('sqlite'));
    self::assertSame(['staging'], $namespaces->byConfig('sqlite'));
    self::assertSame(['archive', 'staging', 'zz'], $namespaces->defined('sqlite'));
    self::assertSame(['Pre-view'], $namespaces->defined('neo4j'));
    self::assertSame([], $namespaces->defined('drupal'));

    $namespaces->addDefined('drupal', 'more');
    $namespaces->addDefined('drupal', 'more');
    $namespaces->removeDefined('sqlite', 'archive');
    $namespaces->removeDefined('sqlite', 'staging');
    self::assertSame([
      ['connection' => 'neo4j', 'namespace' => 'Pre-view'],
      ['connection' => 'drupal', 'namespace' => 'more'],
    ], $this->config('graph.settings')->get('namespaces'));
    // The namespace from graph.namespaces stays.
    self::assertSame(['archive', 'zz'], $namespaces->defined('sqlite'));
  }

  /**
   * Tests that the Namespaces page of each connection offers the known namespaces.
   *
   * The page offers the default namespace of the connection, the namespaces defined for the connection, and the
   * namespaces in which the adapter has a graph. The chosen namespace is selected. A namespace that cannot be reached
   * says so. The Connections page shows the name of the chosen namespace.
   */
  public function testKnownNamespaces(): void {
    $this->config('graph.settings')
      ->set('namespaces', [
        ['connection' => 'drupal', 'namespace' => 'defined_only'],
        ['connection' => 'neo4j', 'namespace' => 'staging'],
      ])
      ->set('connection-namespaces', ['neo4j' => 'staging'])
      ->save();
    $this->defaultDrupal();
    $graph = $this->adapters()->get('drupal')->withNamespace('connections_test');
    try {
      $graph->ensureSchema();
      $drupal = $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->container->get(GraphConnections::class)->get('drupal'));
    }
    finally {
      $graph->drop();
    }

    // Other tests that run at the same time on the same database have a graph in the namespace of their table prefix.
    $notOtherTest = static fn(?string $namespace): bool => 1 !== \preg_match('/^test\d+$/', $namespace ?? '');
    self::assertSame([NULL, 'connections_test', 'defined_only'], \array_filter($drupal['#namespaces'], $notOtherTest) |> \array_values(...));
    self::assertSame(GraphNamespacesForm::id('drupal', NULL), $drupal['namespaces']['chosen']['#default_value']);
    self::assertSame('Default', (string) $drupal['namespaces']['chosen'][GraphNamespacesForm::id('drupal', NULL)]['name']['label']['#plain_text']);
    self::assertFalse($drupal['namespaces']['unreachable']['#access']);

    $neo4j = $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->container->get(GraphConnections::class)->get('neo4j'));
    self::assertSame([NULL, 'staging'], \array_values($neo4j['#namespaces']));
    self::assertSame(GraphNamespacesForm::id('neo4j', 'staging'), $neo4j['namespaces']['chosen']['#default_value']);
    self::assertTrue($neo4j['namespaces']['unreachable']['#access']);

    $html = $this->connectionsHtml();
    self::assertMatchesRegularExpression('#<th>Connection</th>\s*<th>Adapter</th>\s*<th colspan="2">Namespace</th>#', $html);
    self::assertMatchesRegularExpression('#<td>drupal</td>\s*<td>Drupal database</td>\s*<td>Default</td>#', $html);
    self::assertMatchesRegularExpression('#<td>neo4j</td>\s*<td>Neo4j</td>\s*<td>staging</td>#', $html);
    self::assertMatchesRegularExpression('#<a href="/admin/config/graph/connections/neo4j/namespaces"[^>]*class="use-ajax[^"]*"[^>]*data-dialog-type="modal"#', $html);
    // No DSN, as a DSN may contain credentials.
    self::assertStringNotContainsString('secret', $html);
  }

  /**
   * Tests that a connection with a namespace in the DSN offers that namespace as the default, when no namespace is
   * chosen.
   */
  public function testDsnNamespace(): void {
    $this->setSetting('graph', ['connections' => ['sqlite' => 'sqlite:///nowhere/graph.db?namespace=staging']]);
    $this->container->get('kernel')->rebuildContainer();

    self::assertSame('staging', $this->container->get(GraphConnections::class)->dsnNamespace('sqlite'));
    self::assertNull($this->container->get(GraphConnections::class)->dsnNamespace('drupal'));
    self::assertMatchesRegularExpression('#<td>sqlite</td>\s*<td>[^<]*</td>\s*<td>Default \(staging, from the DSN\)</td>#', $this->connectionsHtml());
    $sqlite = $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->container->get(GraphConnections::class)->get('sqlite'));
    self::assertSame('Default (staging, from the DSN)', (string) $sqlite['namespaces']['chosen'][GraphNamespacesForm::id('sqlite', NULL)]['name']['label']['#plain_text']);
  }

  /**
   * Tests that the Namespaces page rejects a namespace the connection adapter does not accept.
   */
  public function testNamespaceRejected(): void {
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'namespaces' => [['connection' => 'drupal', 'namespace' => 'Not-One']]]);
    $this->defaultDrupal();

    self::assertNotSame([], $this->submitNamespace('drupal', 'Not-One', FALSE));
    self::assertSame([], $this->config('graph.settings')->get('connection-namespaces'));
  }

  /**
   * Tests that the command chooses the namespace of the connection.
   *
   * Without a namespace, the chosen namespace stays. An empty string ('') means no namespace.
   */
  public function testCommandNamespace(): void {
    $tester = $this->runCommand('drupal', 'Not-One');
    self::assertSame(Command::INVALID, $tester->getStatusCode());
    self::assertNull($this->config('graph.settings')->get('default-connection'));

    $tester = $this->runCommand('drupal', 'staging');
    self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    self::assertStringContainsString('in the namespace staging', $tester->getDisplay());
    self::assertSame(['drupal' => 'staging'], $this->config('graph.settings')->get('connection-namespaces'));
    $this->container->get('kernel')->rebuildContainer();
    self::assertSame(['drupal' => 'staging'], $this->container->getParameter('graph.connection_namespaces'));

    $this->runCommand('sqlite');
    $this->runCommand('drupal');
    self::assertSame(['drupal' => 'staging'], $this->config('graph.settings')->get('connection-namespaces'));

    $this->runCommand('drupal', '');
    self::assertSame([], $this->config('graph.settings')->get('connection-namespaces'));
  }

  /**
   * Tests that with graph.default setting the connection, the namespace is chosen anyway.
   */
  public function testCommandNamespaceGraphDefault(): void {
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'default' => 'neo4j']);
    $this->container->get('kernel')->rebuildContainer();

    $tester = $this->runCommand('neo4j', 'staging');
    self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    self::assertSame(['neo4j' => 'staging'], $this->config('graph.settings')->get('connection-namespaces'));
  }

  private function adapters(): DependencyInjection\GraphAdapterLocator {
    $adapters = $this->container->get(DependencyInjection\GraphAdapterLocator::class);
    self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
    return $adapters;
  }

  private function runCommand(string $name, ?string $namespace = NULL): CommandTester {
    $command = $this->container->get(GraphDefaultConnectionCommand::class);
    self::assertInstanceOf(GraphDefaultConnectionCommand::class, $command);
    $tester = new CommandTester($command);
    $tester->execute(['connection' => $name] + ($namespace === NULL ? [] : ['namespace' => $namespace]), ['decorated' => FALSE]);
    return $tester;
  }

  /**
   * Renders the connections table of the Connections page.
   */
  private function connectionsHtml(): string {
    $table = GraphConnectionsController::create(\Drupal::getContainer())->page()['connections'];
    self::assertIsArray($table);
    return (string) $this->container->get('renderer')->renderInIsolation($table);
  }

  /**
   * Submits the Settings page with the default connection.
   *
   * An empty string ('') chooses the connection of the default graph.
   */
  private function submit(string $name): void {
    $form_state = (new FormState())->setValues(['default-connection' => $name, 'op' => 'Save configuration']);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
  }

  /**
   * Makes drupal the default connection.
   *
   * The store is built with the routes, which building a URL builds, and the neo4j server is not available.
   */
  private function defaultDrupal(): void {
    $this->config('graph.settings')->set('default-connection', 'drupal')->save();
    $this->container->get('kernel')->rebuildContainer();
  }

  /**
   * Submits the Namespaces page of a connection with a chosen namespace.
   *
   * NULL chooses the default namespace.
   *
   * @return array<string, mixed>
   *   The validation errors.
   */
  private function submitNamespace(string $connection, ?string $namespace, bool $valid = TRUE): array {
    $form_state = (new FormState())->setValues(['chosen' => GraphNamespacesForm::id($connection, $namespace)]);
    $form_state->addBuildInfo('args', [$this->container->get(GraphConnections::class)->get($connection)]);
    $this->container->get('form_builder')->submitForm(GraphNamespacesForm::class, $form_state);
    if ($valid) {
      self::assertSame([], $form_state->getErrors());
    }
    return $form_state->getErrors();
  }

  /**
   * Checks whether the kernel was told to rebuild the container on the next request.
   */
  private function containerInvalidated(): bool {
    $kernel = $this->container->get('kernel');
    return (new \ReflectionProperty($kernel, 'containerNeedsRebuild'))->getValue($kernel) === TRUE;
  }

}
