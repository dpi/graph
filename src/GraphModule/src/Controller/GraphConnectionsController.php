<?php

declare(strict_types=1);

namespace Drupal\graph\Controller;

use Dpi\Graph\Adapter;
use Drupal\Component\Serialization\Json;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\graph\Form\GraphNamespacesForm;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphConnection;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use function Safe\preg_replace;

/**
 * Shows the Connections page and handles the namespace requests.
 *
 * @internal
 *
 * @phpstan-import-type CreateFailure from GraphNamespacesForm
 */
final class GraphConnectionsController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly FormBuilderInterface $formBuilder,
    private readonly GraphConnections $connections,
    private readonly GraphNamespaces $namespaces,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function page(): array {
    return [
      'connections' => $this->connectionsTable(),
      'help' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('A namespace is a graph of its own on a connection. The default connection, for code and API use, is chosen on the <a href=":settings">Settings page</a>. The default graph is configured on the <a href=":graphs">Graphs page</a>.', [
          ':settings' => Url::fromRoute('graph.settings')->toString(),
          ':graphs' => Url::fromRoute('entity.graph.collection')->toString(),
        ]),
      ],
      'adapters' => $this->adapters(),
    ];
  }

  /**
   * Gets the title of the Namespaces page, also used for the modal.
   */
  public function namespacesTitle(GraphConnection $connection): TranslatableMarkup {
    return $this->t('Namespaces of @connection', ['@connection' => $connection->name]);
  }

  /**
   * Counts the nodes and edges in a namespace.
   *
   * The namespace comes from ?namespace=, and none means the default namespace. The response contains the two counts,
   * by the ids in the table. The edge count is swapped in out of band.
   *
   * @phpstan-return array<string, mixed>
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *    When there is no such connection.
   */
  public function counts(?GraphConnection $connection = NULL, #[MapQueryParameter] ?string $namespace = NULL): array {
    $connection = self::name($connection);
    $namespace = self::namespace($namespace);
    $id = GraphNamespacesForm::id($connection, $namespace);
    $counts = $this->namespaces->counts($connection, $namespace);
    $nodes = $counts === NULL ? $this->t('Unknown') : \number_format($counts->nodes());
    $edges = $counts === NULL ? $this->t('Unknown') : \number_format($counts->edges());

    return [
      'nodes' => (new Pinto\GraphNamespaceCount(id: "{$id}-nodes", count: $nodes, attributes: new Attribute()))(),
      'edges' => (new Pinto\GraphNamespaceCount(id: "{$id}-edges", count: $edges, attributes: new Attribute()))(),
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Creates a namespace of the connection, from the namespace in the request body.
   *
   * The schema of the namespace is created, and the namespace is defined on the Connections page.
   *
   * @return array<string, mixed>
   *   The namespaces table.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *    When there is no such connection.
   */
  public function createNamespace(Request $request, ?GraphConnection $connection = NULL): array {
    $connection = self::name($connection);
    $namespace = \trim((string) $request->request->get('new-namespace', ''));
    $accepts = $namespace === '' ? NULL : $this->namespaces->accepts($connection, $namespace);
    $error = match (TRUE) {
      $namespace === '' => $this->t('Enter a namespace.'),
      $accepts === NULL => $this->t('The @connection connection cannot be reached.', ['@connection' => $connection]),
      !$accepts => $this->t('The @connection connection does not accept %namespace as a namespace.', ['@connection' => $connection, '%namespace' => $namespace]),
      \in_array($namespace, [...$this->namespaces->defined($connection), ...$this->namespaces->stored($connection) ?? [], $this->namespaces->chosen($connection), $this->connections->dsnNamespace($connection)], TRUE) => $this->t('The @connection connection already has the namespace %namespace.', ['@connection' => $connection, '%namespace' => $namespace]),
      default => NULL,
    };
    if ($error === NULL) {
      $error = $this->attempt(function () use ($connection, $namespace): void {
        $this->namespaces->adapter($connection, $namespace)->ensureSchema();
        $this->namespaces->addDefined($connection, $namespace);
      }, $connection);
    }

    return $this->table($connection, $error === NULL ? NULL : ['error' => $error, 'value' => $namespace]);
  }

  /**
   * Empties a namespace of the connection, from the namespace in the request body.
   *
   * No namespace means the default namespace. The nodes, edges and paths are deleted.
   *
   * @return array<string, mixed>
   *   The namespaces table.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *    When there is no such connection.
   */
  public function emptyNamespace(Request $request, ?GraphConnection $connection = NULL): array {
    $connection = self::name($connection);
    $namespace = self::namespace($request->request->get('namespace'));
    $error = $this->attempt(fn () => $this->namespaces->adapter($connection, $namespace)->reset(), $connection);

    return $this->table($connection, $error === NULL ? NULL : ['error' => $error, 'value' => '']);
  }

  /**
   * Deletes a namespace of the connection, from the namespace in the request body.
   *
   * The default namespace is never deleted. The data and the schema of the namespace are deleted, and the namespace is
   * removed from the Connections page.
   *
   * @return array<string, mixed>
   *   The namespaces table.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *    When there is no such connection.
   */
  public function deleteNamespace(Request $request, ?GraphConnection $connection = NULL): array {
    $connection = self::name($connection);
    $namespace = self::namespace($request->request->get('namespace'));
    $error = $namespace === NULL
      ? $this->t("The default namespace cannot be deleted; empty it instead.")
      : $this->attempt(function () use ($connection, $namespace): void {
        $this->namespaces->adapter($connection, $namespace)->drop();
        $this->namespaces->removeDefined($connection, $namespace);
      }, $connection);

    return $this->table($connection, $error === NULL ? NULL : ['error' => $error, 'value' => '']);
  }

  /**
   * Builds the namespaces table of a connection, the same as on the Namespaces page of the connection.
   *
   * $failed contains the error, and the namespace entered to create.
   *
   * @phpstan-param CreateFailure|null $failed
   * @phpstan-return array<string, mixed>
   */
  private function table(string $connection, ?array $failed = NULL): array {
    $form = $this->formBuilder->getForm(GraphNamespacesForm::class, $this->connections->get($connection), $failed);
    \assert(\is_array($form['namespaces']));

    return $form['namespaces'] + ['#cache' => ['max-age' => 0]];
  }

  /**
   * Builds a row per connection: the name, the adapter, and the namespace, with a button to change the namespace.
   *
   * @phpstan-return array<string, mixed>
   */
  private function connectionsTable(): array {
    $table = [
      '#type' => 'table',
      '#caption' => $this->t('Connections'),
      // The namespace name, then the button in a separate column, so the names line up.
      '#header' => [$this->t('Connection'), $this->t('Adapter'), ['data' => $this->t('Namespace'), 'colspan' => 2]],
    ];
    foreach ($this->connections->names() as $name) {
      $table[$name] = [
        'name' => ['#plain_text' => $name],
        'adapter' => ['#markup' => $this->adapter($this->connections->adapterType($name), $this->connections->scheme($name))],
        ...$this->namespaceCells($name, $this->namespaces->chosen($name) ?? ''),
      ];
    }

    return $table;
  }

  /**
   * Builds the namespace cells of a connection.
   *
   * One cell shows the namespace name. The other cell has a button that opens the Namespaces page of the connection in
   * a modal, to change the namespace.
   *
   * @return array{namespace: array<string, mixed>, change: array<string, mixed>}
   *   The two cells.
   */
  private function namespaceCells(string $name, string $chosen): array {
    $dsn = $this->connections->dsnNamespace($name);

    return [
      'namespace' => [
        '#plain_text' => (string) match (TRUE) {
          $chosen !== '' => $chosen,
          $dsn === NULL => $this->t('Default'),
          default => $this->t('Default (@namespace, from the DSN)', ['@namespace' => $dsn]),
        },
      ],
      'change' => [
        '#type' => 'link',
        '#title' => $this->t('Change'),
        '#url' => Url::fromRoute('graph.connections.namespaces', ['connection' => $name]),
        '#attributes' => [
          'class' => ['use-ajax', 'button', 'button--small'],
          'data-dialog-type' => 'modal',
          'data-dialog-options' => Json::encode(['width' => 800]),
          'aria-label' => $this->t('Change the namespace of @connection', ['@connection' => $name]),
        ],
        '#attached' => ['library' => ['core/drupal.dialog.ajax']],
      ],
    ];
  }

  /**
   * Describes the adapter of a connection.
   *
   * The description is the adapter label, with any requirement that is not installed, or says that the scheme has no
   * adapter.
   */
  private function adapter(?Adapter\Factory\AsGraphAdapter $type, string $scheme): TranslatableMarkup {
    return match (TRUE) {
      $type === NULL => $this->t('No adapter takes %scheme://', ['%scheme' => $scheme]),
      $type->missing() !== [] => $this->t('@label, which needs @missing', ['@label' => $type->label, '@missing' => \implode(', ', $type->missing())]),
      default => $this->t('@label', ['@label' => $type->label]),
    };
  }

  /**
   * Builds the list of every adapter a connection could use, and how to add a connection.
   *
   * The list is open when only the Drupal database is set up.
   *
   * @phpstan-return array<string, mixed>
   */
  private function adapters(): array {
    $adapters = [
      '#type' => 'details',
      '#title' => $this->t('Adding a connection'),
      '#description' => $this->t('Each connection has a name and a DSN. The scheme of the DSN, such as <code>falkordb://</code>, determines which adapter the connection uses. Define connections in a <code>services.yml</code> file or in <code>settings.php</code>, then rebuild caches.'),
      '#open' => \count($this->connections->names()) === 1,
    ];
    $adapters['examples'] = (new Pinto\GraphConnectionExamples('falkordb', 'falkordb://falkordb:6379/drupal'))();

    $rows = [];
    foreach ($this->connections->adapterTypes() as $type) {
      $missing = $type->missing();
      $rows[] = [
        ['data' => ['#plain_text' => $type->label]],
        ['data' => ['#plain_text' => \implode(', ', \array_map(static fn (string $scheme): string => "{$scheme}://", $type->schemes))]],
        ['data' => $type->dsn === '' ? [] : (new Pinto\GraphConnectionDsn($type->dsn))()],
        $missing === [] ? $this->t('Ready') : $this->t('Requires @missing', ['@missing' => \implode(', ', $missing)]),
      ];
    }
    $adapters['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Adapter'), $this->t('Schemes'), $this->t('Example DSN'), $this->t('Status')],
      '#rows' => $rows,
    ];

    return $adapters;
  }

  /**
   * Runs a change to a store, and returns the error, or NULL.
   *
   * A driver may quote the DSN in the error, so the error itself is not shown.
   */
  private function attempt(\Closure $change, string $connection): ?TranslatableMarkup {
    try {
      $change();
      return NULL;
    }
    catch (\InvalidArgumentException $e) {
      return $this->t('@message', ['@message' => preg_replace('~[a-z][a-z0-9+.-]*://\S+~i', '[DSN hidden]', $e->getMessage())]);
    }
    catch (\Throwable) {
      return $this->t('The @connection connection cannot be reached.', ['@connection' => $connection]);
    }
  }

  /**
   * Gets the name of the connection of a route.
   *
   * $connection is NULL when the site has no connection with the name in the path (GraphConnectionEnhancer).
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When there is no such connection.
   */
  private static function name(?GraphConnection $connection): string {
    return $connection->name ?? throw new NotFoundHttpException();
  }

  /**
   * Gets a namespace from a request value.
   *
   * NULL, for the default namespace, is returned when there is no namespace.
   */
  private static function namespace(mixed $value): ?string {
    return \is_string($value) && $value !== '' ? $value : NULL;
  }

}
