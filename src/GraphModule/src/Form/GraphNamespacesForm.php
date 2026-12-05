<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shows the Namespaces page of a connection.
 *
 * The Connections page (GraphConnectionsController) opens the page in a modal. The page lists the namespaces of the
 * connection (GraphNamespaces), each with counts, and buttons to empty or delete the namespace. A field creates a
 * namespace. The table radios choose the namespace the connection uses. Each button sends an htmx request, and the
 * response is the table.
 *
 * The chosen namespace is built into the container (GraphServiceProvider), so saving the form rebuilds the container
 * (GraphConnectionsSubscriber).
 *
 * @internal
 *
 * @phpstan-type CreateFailure array{error: \Drupal\Core\StringTranslation\TranslatableMarkup, value: string}
 */
final class GraphNamespacesForm extends ConfigFormBase {

  /**
   * The id of the table wrapper, which each table request replaces.
   */
  public const TABLE = 'graph-namespaces';

  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    protected readonly GraphConnections $connections,
    protected readonly GraphNamespaces $namespaces,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  public function getFormId(): string {
    return 'graph_namespaces';
  }

  /**
   * @phpstan-return list<string>
   */
  protected function getEditableConfigNames(): array {
    return ['graph.settings'];
  }

  /**
   * Builds the namespaces form of a connection.
   *
   * $failed contains the error from the last request, and the namespace entered to create.
   *
   * @phpstan-param array<string, mixed> $form
   * @phpstan-param CreateFailure|null $failed
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $connection = NULL, ?array $failed = NULL): array {
    if ($connection === NULL || !\in_array($connection, $this->connections->names(), TRUE)) {
      throw new NotFoundHttpException();
    }
    $form['#connection'] = $connection;
    $chosen = $this->chosen($connection);
    $dsn = $this->connections->dsnNamespace($connection);
    $stored = $this->namespaces->stored($connection);

    // The radio values are the row ids, as a namespace name can contain any characters, including ''.
    $form['#namespaces'] = [self::id($connection, NULL) => NULL];
    foreach ($this->known($connection, $stored) as $namespace) {
      $form['#namespaces'][self::id($connection, $namespace)] = $namespace;
    }

    $form['namespaces'] = [
      '#type' => 'container',
      '#attributes' => ['id' => self::TABLE],
    ];
    $form['namespaces']['chosen'] = [
      '#type' => 'table',
      '#header' => [$this->t('Namespace'), $this->t('Nodes'), $this->t('Edges'), $this->t('Operations')],
      '#tableselect' => TRUE,
      '#multiple' => FALSE,
      '#after_build' => [[self::class, 'radioHeader']],
      '#default_value' => self::id($connection, $chosen),
    ];
    foreach ($form['#namespaces'] as $id => $namespace) {
      $label = match (TRUE) {
        $namespace !== NULL => $namespace,
        $dsn === NULL => $this->t('Default'),
        default => $this->t('Default (@namespace, from the DSN)', ['@namespace' => $dsn]),
      };
      $form['namespaces']['chosen'][$id] = $this->row($connection, $namespace, $label);
    }
    $form['namespaces']['unreachable'] = [
      '#type' => 'item',
      '#markup' => $this->t('Its other namespaces could not be read: it cannot be reached.'),
      '#access' => $stored === NULL,
    ];
    $form['namespaces']['create'] = $this->createField($connection, $failed);

    // The form shows what the stores have now.
    $form['#cache'] = ['max-age' => 0];

    return parent::buildForm($form, $form_state);
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // The adapter decides which namespace names are valid. When the adapter cannot be built, the namespace is accepted.
    [$connection, $chosen] = self::selected($form, $form_state);
    if ($chosen !== NULL && $this->namespaces->accepts($connection, $chosen) === FALSE) {
      $form_state->setErrorByName('chosen', $this->t('The @connection connection does not accept %namespace as a namespace.', ['@connection' => $connection, '%namespace' => $chosen]));
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    [$connection, $chosen] = self::selected($form, $form_state);
    $config = $this->config('graph.settings');
    $namespaces = $config->get('connection-namespaces');
    $namespaces = \is_array($namespaces) ? $namespaces : [];
    unset($namespaces[$connection]);
    if ($chosen !== NULL) {
      $namespaces[$connection] = $chosen;
    }
    $config->set('connection-namespaces', $namespaces)->save();

    parent::submitForm($form, $form_state);
    $form_state->setRedirect('graph.connections');
  }

  /**
   * Gives the radio column, which the table adds, an empty header while the table is built.
   *
   * @param array<string, mixed> $element
   *   The namespaces table.
   *
   * @phpstan-return array<string, mixed>
   */
  public static function radioHeader(array $element): array {
    if (\is_array($element['#header'] ?? NULL) && ($element['#header'][0] ?? NULL) === '') {
      $element['#header'][0] = new TranslatableMarkup('In use');
    }
    return $element;
  }

  /**
   * Gets the connection, and the namespace chosen by the radios.
   *
   * NULL means the default namespace.
   *
   * @phpstan-param array<mixed> $form
   *
   * @return array{string, string|null}
   *   The connection and the namespace.
   */
  private static function selected(array $form, FormStateInterface $form_state): array {
    $connection = $form['#connection'] ?? NULL;
    if (!\is_string($connection)) {
      throw new \LogicException('The form was built without a connection.');
    }
    $namespaces = \is_array($form['#namespaces'] ?? NULL) ? $form['#namespaces'] : [];
    $id = $form_state->getValue('chosen');
    $chosen = \is_string($id) ? ($namespaces[$id] ?? NULL) : NULL;

    return [$connection, \is_string($chosen) ? $chosen : NULL];
  }

  /**
   * Gets the id used to name the row of a namespace and the row elements.
   *
   * A namespace name can contain any characters the adapter accepts, and two names can differ only by case, so the
   * names are not used directly.
   */
  public static function id(string $connection, ?string $namespace): string {
    return Html::getClass('graph-namespace-' . \hash('xxh3', $connection . "\0" . ($namespace ?? "\0")));
  }

  /**
   * Gets the saved namespace the connection uses.
   *
   * NULL means the default namespace.
   */
  private function chosen(string $connection): ?string {
    $namespaces = $this->config('graph.settings')->get('connection-namespaces');
    $chosen = \is_array($namespaces) ? ($namespaces[$connection] ?? NULL) : NULL;
    return \is_string($chosen) && $chosen !== '' ? $chosen : NULL;
  }

  /**
   * Builds the row of a namespace: the name, the counts (loaded later), and the buttons.
   *
   * @return array<string, mixed>
   *   The row.
   */
  private function row(string $connection, ?string $namespace, TranslatableMarkup|string $label): array {
    $id = self::id($connection, $namespace);
    $nodes = [];
    (new Htmx())
      ->get(Url::fromRoute('graph.connections.namespace_counts', ['connection' => $connection], ['query' => $namespace === NULL ? [] : ['namespace' => $namespace]]))
      ->trigger('load')
      ->select("#{$id}-nodes")
      ->selectOob("#{$id}-edges")
      ->target("#{$id}-nodes")
      ->swap('outerHTML')
      ->applyTo($nodes);
    $nodes['count'] = (new Pinto\GraphNamespaceCount("{$id}-nodes", $this->t('Counting…'), self::attributes($nodes)))();

    $note = $namespace !== NULL && \in_array($namespace, $this->namespaces->byParameter($connection), TRUE)
      ? ' (' . $this->t('defined by <code>graph.namespaces</code>') . ')'
      : '';

    $operations = [
      'empty' => $this->button($this->t('Empty'), 'graph.connections.namespace_empty', $connection, $namespace, $namespace === NULL
      ? $this->t('Empty the default namespace of @connection? Its nodes, edges and paths are deleted.', ['@connection' => $connection])
      : $this->t('Empty the namespace @namespace of @connection? Its nodes, edges and paths are deleted.', ['@namespace' => $namespace, '@connection' => $connection])),
    ];
    if ($namespace !== NULL) {
      $operations['delete'] = $this->button($this->t('Delete'), 'graph.connections.namespace_delete', $connection, $namespace, $this->t('Delete the namespace @namespace of @connection? Its graph is deleted altogether.', ['@namespace' => $namespace, '@connection' => $connection]));
    }

    return [
      'name' => ['label' => ['#plain_text' => (string) $label], 'note' => ['#markup' => $note]],
      'nodes' => $nodes,
      'edges' => (new Pinto\GraphNamespaceCount("{$id}-edges", '', new Attribute()))(),
      'operations' => $operations,
    ];
  }

  /**
   * Builds a button that posts the namespace to a route, after a confirmation, and replaces the table with the
   * response.
   *
   * @phpstan-return array<string, mixed>
   */
  private function button(TranslatableMarkup $label, string $route, string $connection, ?string $namespace, TranslatableMarkup $confirm): array {
    $button = [];
    $url = Url::fromRoute($route, ['connection' => $connection]);
    (new Htmx())
      ->post($url)
      ->vals(['namespace' => $namespace ?? ''])
      // Post only the namespace, not the rest of the form the button is in.
      ->params('namespace')
      ->confirm((string) $confirm)
      ->select('#' . self::TABLE)
      ->target('#' . self::TABLE)
      ->swap('outerHTML')
      ->applyTo($button);
    self::csrfToken($button, $url);
    $button['button'] = (new Pinto\GraphNamespaceButton($label, self::attributes($button)))();

    return $button;
  }

  /**
   * Builds a field and a button to create a namespace, with the last error.
   *
   * The button posts the field only, as the enclosing form belongs to the page. The button is the first submit button
   * of the form, so Enter in the field presses the button, not Save.
   *
   * $failed contains the last error, and the namespace entered.
   *
   * @phpstan-param CreateFailure|null $failed
   * @phpstan-return array<string, mixed>
   */
  private function createField(string $connection, ?array $failed): array {
    $id = self::id($connection, NULL) . '-create';
    $button = ['#attributes' => []];
    $url = Url::fromRoute('graph.connections.namespace_create', ['connection' => $connection]);
    (new Htmx())
      ->post($url)
      ->params('namespace')
      ->select('#' . self::TABLE)
      ->target('#' . self::TABLE)
      ->swap('outerHTML')
      ->applyTo($button);
    self::csrfToken($button, $url);
    $attributes = self::attributes($button);

    $button += [
      '#type' => 'inline_template',
      '#template' => '<div class="form-item"><label for="{{ id }}" class="visually-hidden">{{ label }}</label><input type="text" id="{{ id }}" name="namespace" value="{{ value }}" placeholder="{{ placeholder }}" class="form-text form-element form-element--type-text{{ error ? " error" }}"{{ error ? " aria-invalid=\"true\"" }}> <button type="submit"{{ attributes.addClass("button", "button--small") }}>{{ button }}</button>{% if error %}<div class="form-item__error-message">{{ error }}</div>{% endif %}</div>',
      '#context' => [
        'attributes' => $attributes,
        'id' => $id,
        'label' => $this->t('New namespace of @connection', ['@connection' => $connection]),
        'placeholder' => $this->t('New namespace'),
        'button' => $this->t('Create'),
        'value' => $failed['value'] ?? '',
        'error' => $failed['error'] ?? NULL,
      ],
    ];

    return $button;
  }

  /**
   * Gets the namespaces of a connection, apart from the default namespace.
   *
   * These are the defined namespaces, the namespaces in which the connection has a graph ($stored), and the chosen
   * namespace. $stored is NULL when the connection cannot be reached.
   *
   * @phpstan-param list<string>|null $stored
   *
   * @return list<string>
   *   The namespaces, sorted.
   */
  private function known(string $connection, ?array $stored): array {
    $chosen = $this->chosen($connection);
    $known = \array_diff(\array_unique([
      ...$this->namespaces->defined($connection),
      ...$stored ?? [],
      ...($chosen === NULL ? [] : [$chosen]),
    ]), [$this->connections->dsnNamespace($connection)]);
    \sort($known);

    return $known;
  }

  /**
   * Makes the element send the CSRF token in the URL of a route.
   *
   * Htmx::post() keeps only the cacheability of the given URL, not the attachments, so the token placeholder
   * (RouteProcessorCsrf) is never replaced and the request is refused. The URL metadata contains the replacement of the
   * placeholder. The replacement is the same value, as the placeholder is the hash of the path.
   *
   * $element is the render array that contains $url.
   *
   * @phpstan-param array<mixed> $element
   */
  private static function csrfToken(array &$element, Url $url): void {
    BubbleableMetadata::createFromRenderArray($element)
      ->merge(BubbleableMetadata::createFromObject($url->toString(TRUE)))
      ->applyTo($element);
  }

  /**
   * Removes the attributes from a render array, for a theme object to render.
   *
   * Everything else htmx added (the script, the cacheability) stays on the render array, around the theme object.
   *
   * @phpstan-param array<mixed> $element
   */
  private static function attributes(array &$element): Attribute {
    $attributes = $element['#attributes'] ?? [];
    unset($element['#attributes']);
    return $attributes instanceof Attribute ? $attributes : new Attribute(\is_array($attributes) ? $attributes : []);
  }

}
