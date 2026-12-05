<?php

declare(strict_types=1);

namespace Drupal\graph\Entity\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphNamespaces;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Sync\GraphUpdates;

/**
 * Adds or edits a graph (Graph).
 *
 * The form sets where the graph is stored, the sources (any source the site has, see GraphSources), and how the graph
 * is kept up to date.
 *
 * The form validates that:
 * - no two graphs are stored in the same namespace of a connection.
 * - the namespace is defined by the site for the connection (GraphNamespaces::defined()), and accepted by the
 *   connection adapter.
 * - a graph kept up to date as content is saved has content in the sources.
 *
 * @internal
 */
final class GraphForm extends EntityForm {

  public function __construct(
    protected readonly GraphConnections $connections,
    protected readonly GraphNamespaces $namespaces,
    protected readonly GraphSources $sources,
  ) {
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $graph = $this->entity;
    \assert($graph instanceof Graph);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $graph->label(),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $graph->id(),
      '#machine_name' => ['exists' => [Graph::class, 'load']],
      '#disabled' => !$graph->isNew(),
    ];

    $form['stored'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Stored in'),
    ];
    $connections = $this->connections->names();
    $form['stored']['connection'] = [
      '#type' => 'radios',
      '#title' => $this->t('Connection'),
      '#options' => \array_combine($connections, $connections),
      '#default_value' => $graph->connection() !== '' ? $graph->connection() : ($connections[0] ?? NULL),
      '#required' => TRUE,
      '#parents' => ['connection'],
      // The radio of each connection, by name, says which kind of database the connection is.
    ] + \array_map(fn (string $name): array => ['#description' => $this->connections->adapterType($name)->label ?? ''], \array_combine($connections, $connections));
    // A namespace field for each connection, with the namespaces the site defines for the connection
    // (GraphNamespaces::defined()). The field is shown while the connection is chosen.
    $form['stored']['namespace'] = [
      '#type' => 'container',
      '#tree' => TRUE,
      '#parents' => ['namespace'],
    ];
    foreach ($connections as $connection) {
      $defined = $this->namespaces->defined($connection);
      $current = $graph->connection() === $connection ? $graph->namespace() : NULL;
      $options = ['' => $this->t('Default')] + \array_combine($defined, $defined);
      // A namespace that is no longer defined is still offered. Saving the graph then rejects the namespace, instead of
      // moving the graph to the default namespace of the connection.
      if ($current !== NULL && !isset($options[$current])) {
        $options[$current] = $this->t('@namespace (not defined)', ['@namespace' => $current]);
      }
      $form['stored']['namespace'][$connection] = [
        '#type' => 'radios',
        '#title' => $this->t('Namespace'),
        '#options' => $options,
        '#default_value' => $current ?? '',
        '#description' => $this->t("The connection's own, or a namespace the site defines for @connection: on the connection's <a href=\":namespaces\">Namespaces page</a>, or by <code>graph.namespaces</code>.", [
          '@connection' => $connection,
          ':namespaces' => Url::fromRoute('graph.connections.namespaces', ['connection' => $connection])->toString(),
        ]),
        '#states' => [
          'visible' => [':input[name="connection"]' => ['value' => $connection]],
        ],
      ];
    }

    $sources = $this->sources->all();
    $form['sources'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Sources'),
      '#required' => TRUE,
      '#options' => \array_map(static fn (Source\AsGraphSource $source): string => $source->label(), $sources),
      '#default_value' => \array_filter(\array_keys($sources), $graph->hasSource(...)) |> \array_values(...),
      '#description' => $this->t('What the graph is built from: each source adds its nodes and edges when the graph is seeded, with the nodes its edges lead to, so a node more than one source has, such as a menu, has what each source gives. With @files, a file on disk that no file entity has is marked orphaned.', [
        '@files' => $this->sources->label(Source\AsGraphSource::nameOf(Bridge\Source\DrupalFileSystemSource::class)),
      ]),
      // The checkbox of each source, by source name.
    ] + \array_map(static fn (Source\AsGraphSource $source): array => ['#description' => $source->description ?? ''], $sources);

    $form['updates'] = [
      '#type' => 'radios',
      '#title' => $this->t('Kept up to date'),
      '#options' => [
        GraphUpdates::Live->value => $this->t('When seeded, and as content is saved'),
        GraphUpdates::Seed->value => $this->t('Only when seeded'),
      ],
      GraphUpdates::Live->value => [
        '#description' => $this->t("Seeding loads each of the graph's sources, as with Only when seeded. Then, between seeds, each content entity is updated in the graph once saved; what the graph's other sources find, such as menus, the block layout and files on disk, still changes only when seeded. Needs Content."),
      ],
      GraphUpdates::Seed->value => [
        '#description' => $this->t('Only seeding (<code>drush graph:seed</code>) changes the graph, so the graph is as current as the last seed.'),
      ],
      '#default_value' => $graph->updates()->value,
    ];

    return $form;
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $connection = self::string($form_state, 'connection');
    $namespace = self::namespaceOf($form_state, $connection);
    $element = 'namespace][' . $connection;
    if ($namespace !== NULL && !\in_array($namespace, $this->namespaces->defined($connection), TRUE)) {
      $form_state->setErrorByName($element, $this->t('%namespace is not a namespace the site defines for %connection.', ['%connection' => $connection, '%namespace' => $namespace]));
    }
    elseif ($namespace !== NULL && $this->namespaces->accepts($connection, $namespace) === FALSE) {
      $form_state->setErrorByName($element, $this->t('%connection does not accept the namespace %namespace.', ['%connection' => $connection, '%namespace' => $namespace]));
    }

    foreach (Graph::loadMultiple() as $other) {
      if ($other->id() !== $this->entity->id() && $other->connection() === $connection && $other->namespace() === $namespace) {
        $form_state->setErrorByName($element, $this->t('%graph is already stored there.', ['%graph' => $other->label() ?? $other->id() ?? '']));
      }
    }

    if (self::updatesOf($form_state) === GraphUpdates::Live && !\in_array(Source\AsGraphSource::nameOf(Bridge\Source\EntityGraphSource::class), self::sourcesOf($form_state), TRUE)) {
      $form_state->setErrorByName('updates', $this->t('A graph also kept up to date as content is saved must have Content among its sources.'));
    }
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    \assert($entity instanceof Graph);
    $connection = self::string($form_state, 'connection');
    $entity
      ->set('label', self::string($form_state, 'label'))
      ->set('id', self::string($form_state, 'id'))
      ->set('connection', $connection)
      ->set('namespace', self::namespaceOf($form_state, $connection))
      ->set('updates', self::updatesOf($form_state)->value);
    $entity->setSources(self::sourcesOf($form_state));
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $saved = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved the %graph graph.', ['%graph' => $this->entity->label() ?? '']));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));

    return $saved;
  }

  /**
   * Gets a form value, or an empty string when the value is not a string.
   */
  private static function string(FormStateInterface $form_state, string $key): string {
    $value = $form_state->getValue($key);

    return \is_string($value) ? $value : '';
  }

  /**
   * Gets the namespace chosen for the connection.
   *
   * NULL means the default namespace of the connection.
   */
  private static function namespaceOf(FormStateInterface $form_state, string $connection): ?string {
    $namespace = $form_state->getValue(['namespace', $connection]);

    return \is_string($namespace) && $namespace !== '' ? $namespace : NULL;
  }

  /**
   * @return list<string>
   *   The names of the chosen sources.
   */
  private static function sourcesOf(FormStateInterface $form_state): array {
    // The checked sources, in the order the form lists them.
    $checked = $form_state->getValue('sources');

    return \is_array($checked) ? \array_filter($checked, \is_string(...)) |> \array_values(...) : [];
  }

  private static function updatesOf(FormStateInterface $form_state): GraphUpdates {
    return GraphUpdates::tryFrom(self::string($form_state, 'updates')) ?? GraphUpdates::Seed;
  }

}
