<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Adapter;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Drupal\graph\Controller\GraphConnectionsController;
use Drupal\graph\Form\GraphNamespacesForm;
use Drupal\graph\Routing\GraphConnectionEnhancer;
use Drupal\graph\Settings\GraphConnection;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\Neo4jAdapterTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the namespaces table on the Namespaces page of a connection.
 *
 * The table lists the default namespace and the other known namespaces of the connection, with the counts. The table
 * creates, empties and deletes namespaces. The tests use the Drupal database (the drupal connection).
 */
#[CoversClass(GraphConnectionsController::class)]
#[CoversClass(GraphNamespacesForm::class)]
#[CoversClass(GraphConnectionEnhancer::class)]
#[CoversClass(GraphConnections::class)]
#[CoversClass(GraphNamespaces::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphNamespacesTableTest extends KernelTestBase {

  use Neo4jAdapterTrait;
  use UserCreationTrait;

  private const CONNECTIONS = [
    'neo4j' => 'bolt://neo4j:secret@nowhere.invalid:7687',
  ];

  /**
   * The namespace the tests create, empty and delete on the drupal connection.
   */
  private const TEST_NAMESPACE = 'table_test';

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
    // The drupal connection is the default, as the store is built with the routes, and the neo4j server is not
    // available.
    $this->setSetting('graph', ['connections' => self::CONNECTIONS, 'default' => 'drupal']);
    $this->container->get('kernel')->rebuildContainer();
  }

  protected function tearDown(): void {
    $this->graph(self::TEST_NAMESPACE)->drop();
    parent::tearDown();
  }

  /**
   * Tests the table rows.
   *
   * The default namespace of the connection comes first, and cannot be deleted. The known namespaces follow, each with
   * a radio, counts loaded later, and buttons. The field to create a namespace comes last. A namespace that cannot be
   * reached says so.
   */
  public function testTable(): void {
    $this->config('graph.settings')->set('namespaces', [['connection' => 'drupal', 'namespace' => 'defined_only']])->save();
    $this->graph(self::TEST_NAMESPACE)->ensureSchema();

    $form = $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->connection('drupal'));
    // Tests on MySQL and PostgreSQL share one database, so the table can contain namespaces of other tests. The row
    // count comes from the namespaces of the form.
    $namespaces = $form['#namespaces'];
    self::assertIsArray($namespaces);
    self::assertContains(NULL, $namespaces);
    self::assertContains('defined_only', $namespaces);
    self::assertContains(self::TEST_NAMESPACE, $namespaces);
    $rows = \count($namespaces);
    $html = (string) $this->render($form);
    foreach (['Default', 'defined_only', self::TEST_NAMESPACE] as $text) {
      self::assertStringContainsString($text, $html);
    }
    self::assertStringNotContainsString('it cannot be reached', $html);
    self::assertSame($rows, \substr_count($html, 'type="radio"'));
    // An Empty button for each namespace. A Delete button for each namespace apart from the default.
    self::assertSame($rows, \substr_count($html, '>Empty</button>'));
    self::assertSame($rows - 1, \substr_count($html, '>Delete</button>'));
    // The buttons post the enclosing form. Only the button values are named namespace, so the field of a new namespace
    // has another name.
    self::assertSame(1, \substr_count($html, 'name="new-namespace"'));
    self::assertStringNotContainsString('name="namespace"', $html);
    self::assertStringContainsString('hx-get="/admin/config/graph/connections/drupal/counts?namespace=' . self::TEST_NAMESPACE . '"', $html);
    self::assertStringContainsString('hx-trigger="load"', $html);
    // A CSRF token, not the token placeholder.
    \preg_match('~hx-post="/admin/config/graph/connections/drupal/create\?token=([^"]+)"~', $html, $token);
    self::assertNotEmpty($token);
    self::assertTrue($this->container->get('csrf_token')->validate($token[1], 'admin/config/graph/connections/drupal/create'));

    $html = $this->table('neo4j');
    self::assertStringContainsString('Its other namespaces could not be read: it cannot be reached.', $html);
    self::assertSame(1, \substr_count($html, '>Empty</button>'));
    self::assertSame(0, \substr_count($html, '>Delete</button>'));
  }

  /**
   * Tests the node and edge counts of a namespace, and of the default namespace.
   */
  public function testCounts(): void {
    $graph = $this->graph(self::TEST_NAMESPACE);
    $graph->ensureSchema();
    $graph->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());
    $graph->upsertNode(Id\NodeId::of('b'), Props\NodeProps::of());
    $graph->connect(Id\NodeId::of('a'), Id\NodeId::of('b'), Props\EdgeProps::of());

    $build = $this->controller()->counts($this->connection('drupal'), self::TEST_NAMESPACE);
    $html = $this->render($build);
    self::assertMatchesRegularExpression('~-nodes">2</span>.*-edges">1</span>~s', (string) $html);

    $build = $this->controller()->counts($this->connection('drupal'));
    $html = $this->render($build);
    self::assertMatchesRegularExpression('~-nodes">0</span>.*-edges">0</span>~s', (string) $html);

    $build = $this->controller()->counts($this->connection('neo4j'));
    $html = $this->render($build);
    self::assertStringContainsString('Unknown', (string) $html);
  }

  /**
   * Tests that creating a namespace creates the schema and defines the namespace.
   *
   * For a namespace the adapter rejects, or a namespace that already exists, the table shows the reason.
   */
  public function testCreate(): void {
    $html = $this->post('createNamespace', 'Bad/Name');
    self::assertStringContainsString('does not accept <em class="placeholder">Bad/Name</em> as a namespace', $html);
    self::assertStringContainsString('value="Bad/Name"', $html);
    self::assertStringContainsString('Enter a namespace.', $this->post('createNamespace', ' '));

    $html = $this->post('createNamespace', self::TEST_NAMESPACE);
    self::assertStringNotContainsString('form-item__error-message', $html);
    self::assertContains(self::TEST_NAMESPACE, $this->graph(NULL)->namespaces());
    self::assertSame([['connection' => 'drupal', 'namespace' => self::TEST_NAMESPACE]], $this->config('graph.settings')->get('namespaces'));

    self::assertStringContainsString('already has the namespace <em class="placeholder">' . self::TEST_NAMESPACE . '</em>', $this->post('createNamespace', self::TEST_NAMESPACE));
  }

  /**
   * Tests emptying and deleting a namespace.
   *
   * Emptying a namespace deletes the data and keeps the schema. Deleting a namespace drops the namespace and removes
   * the definition, but the default namespace is never deleted.
   */
  public function testEmptyAndDelete(): void {
    $this->post('createNamespace', self::TEST_NAMESPACE);
    $graph = $this->graph(self::TEST_NAMESPACE);
    $graph->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of());

    $this->post('emptyNamespace', self::TEST_NAMESPACE);
    self::assertSame([0, 0], [$graph->counts()->nodes(), $graph->counts()->edges()]);
    self::assertContains(self::TEST_NAMESPACE, $this->graph(NULL)->namespaces());

    self::assertStringContainsString('The default namespace cannot be deleted', $this->post('deleteNamespace', ''));

    $this->post('deleteNamespace', self::TEST_NAMESPACE);
    self::assertNotContains(self::TEST_NAMESPACE, $this->graph(NULL)->namespaces());
    self::assertSame([], $this->config('graph.settings')->get('namespaces'));
  }

  /**
   * Tests that a route of a connection gives the controller the connection, not the name.
   *
   * A route without the default of the enhancer is not changed. The name of a connection that does not exist is
   * removed, so the controller gets no connection.
   */
  public function testConnectionEnhancer(): void {
    $enhancer = $this->container->get(GraphConnectionEnhancer::class);
    self::assertInstanceOf(GraphConnectionEnhancer::class, $enhancer);
    $request = Request::create('/');

    $defaults = $enhancer->enhance([GraphConnectionEnhancer::PARAMETER => 'connection', 'connection' => 'drupal'], $request);
    self::assertInstanceOf(GraphConnection::class, $defaults['connection']);
    self::assertSame('drupal', $defaults['connection']->name);
    self::assertSame($this->container->get(GraphConnections::class)->scheme('drupal'), $defaults['connection']->scheme);

    self::assertArrayNotHasKey('connection', $enhancer->enhance([GraphConnectionEnhancer::PARAMETER => 'connection', 'connection' => 'nowhere'], $request));
    self::assertSame(['connection' => 'drupal'], $enhancer->enhance(['connection' => 'drupal'], $request));

    // Each route of a connection has the default, and the router gives the request the connection.
    $router = $this->container->get('router.no_access_checks');
    foreach (['namespaces', 'counts'] as $page) {
      $match = $router->match('/admin/config/graph/connections/drupal/' . $page);
      self::assertInstanceOf(GraphConnection::class, $match['connection'], $page);
      self::assertSame('drupal', $match['connection']->name, $page);
      self::assertArrayNotHasKey('connection', $router->match('/admin/config/graph/connections/nowhere/' . $page), $page);
    }
    $routes = $this->container->get('router.route_provider');
    foreach (['namespaces', 'namespace_counts', 'namespace_create', 'namespace_empty', 'namespace_delete'] as $name) {
      self::assertSame('connection', $routes->getRouteByName('graph.connections.' . $name)->getDefault(GraphConnectionEnhancer::PARAMETER), $name);
    }

    // The Namespaces page of a connection that does not exist is not found, also for the title of the page.
    $this->expectException(NotFoundHttpException::class);
    $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->connection('nowhere'));
  }

  /**
   * A connection that does not exist is not found.
   */
  public function testUnknownConnection(): void {
    self::assertNull($this->connection('nowhere'));
    $controller = $this->controller();
    $calls = [
      'counts' => static fn(): array => $controller->counts(NULL),
      'createNamespace' => static fn(): array => $controller->createNamespace(Request::create('/', 'POST', ['new-namespace' => self::TEST_NAMESPACE]), NULL),
      'emptyNamespace' => static fn(): array => $controller->emptyNamespace(Request::create('/', 'POST'), NULL),
      'deleteNamespace' => static fn(): array => $controller->deleteNamespace(Request::create('/', 'POST', ['namespace' => self::TEST_NAMESPACE]), NULL),
    ];
    foreach ($calls as $operation => $call) {
      try {
        $call();
        self::fail($operation . ' answers for a connection that does not exist.');
      }
      catch (NotFoundHttpException) {
      }
    }
    // Nothing was created.
    self::assertNotContains(self::TEST_NAMESPACE, $this->graph(NULL)->namespaces());
  }

  /**
   * Tests the responses of the routes of a connection that does not exist.
   *
   * A user with the permission gets a 404. A user without the permission gets a 403 for every connection name, so the
   * response does not say which connections the site has.
   */
  public function testUnknownConnectionResponses(): void {
    $this->installEntitySchema('user');
    $kernel = $this->container->get('http_kernel');
    self::assertInstanceOf(HttpKernelInterface::class, $kernel);
    $status = static fn(string $path): int => $kernel->handle(Request::create('/admin/config/graph/connections/' . $path))->getStatusCode();

    $this->setUpCurrentUser([], ['administer graph']);
    foreach (['namespaces', 'counts'] as $page) {
      self::assertSame(200, $status('drupal/' . $page), $page);
      self::assertSame(404, $status('nowhere/' . $page), $page);
    }

    $this->setUpCurrentUser([], []);
    foreach (['namespaces', 'counts'] as $page) {
      self::assertSame(403, $status('drupal/' . $page), $page);
      self::assertSame(403, $status('nowhere/' . $page), $page);
    }
  }

  /**
   * Tests that the requests that change a store are posts with a CSRF token, and every response is main content.
   */
  public function testRoutes(): void {
    $routes = $this->container->get('router.route_provider');
    foreach (['create', 'empty', 'delete'] as $operation) {
      $route = $routes->getRouteByName("graph.connections.namespace_{$operation}");
      self::assertSame(['POST'], $route->getMethods());
      self::assertSame('TRUE', $route->getRequirement('_csrf_token'));
      self::assertTrue($route->getOption('_htmx_route'));
    }
    self::assertTrue($routes->getRouteByName('graph.connections.namespace_counts')->getOption('_htmx_route'));
    self::assertSame('\\' . GraphNamespacesForm::class, $routes->getRouteByName('graph.connections.namespaces')->getDefault('_form'));
  }

  /**
   * Gets a connection by name, as a route of the connection gives the connection to the controller.
   */
  private function connection(string $name): ?GraphConnection {
    return $this->container->get(GraphConnections::class)->get($name);
  }

  private function controller(): GraphConnectionsController {
    return GraphConnectionsController::create(\Drupal::getContainer());
  }

  /**
   * Renders the Namespaces page of a connection.
   */
  private function table(string $connection): string {
    $form = $this->container->get('form_builder')->getForm(GraphNamespacesForm::class, $this->connection($connection));
    return (string) $this->render($form);
  }

  /**
   * Posts a namespace to an operation on the drupal connection, and renders the table in the response.
   */
  private function post(string $operation, string $namespace): string {
    $build = $this->controller()->{$operation}(Request::create('/', 'POST', [$operation === 'createNamespace' ? 'new-namespace' : 'namespace' => $namespace]), $this->connection('drupal'));
    return (string) $this->render($build);
  }

  /**
   * Gets a namespace of the drupal connection, as set by the DSN of the connection.
   */
  private function graph(?string $namespace): Adapter\GraphAdapterInterface {
    $bases = $this->container->get(DependencyInjection\GraphServiceRegistrar::BASE_ADAPTERS);
    self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $bases);
    $base = $bases->get('drupal');
    return $namespace === NULL ? $base : $base->withNamespace($namespace);
  }

}
