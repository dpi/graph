<?php

declare(strict_types=1);

namespace Drupal\graph\Entity\ListBuilder;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Pinto;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Sync\GraphUpdates;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Graph listing.
 *
 * Each row has a radio that chooses the default graph (graph.settings default-graph), and is saved instantly via HTMX.
 *
 * @internal
 * @phpstan-type GraphsTable array{'#header': array<mixed>, ...<array{select: array{'#id': string, '#wrapper_attributes': array{class?: list<string>}}, name: array<mixed>, '#graph_label': string}>}
 */
final class GraphListBuilder extends ConfigEntityListBuilder implements FormInterface {

  public function __construct(
    EntityTypeInterface $entityType,
    EntityStorageInterface $storage,
    protected readonly GraphConnections $connections,
    protected readonly GraphSources $sources,
    protected readonly FormBuilderInterface $formBuilder,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ?string $defaultConnection = NULL,
    protected readonly bool $defaultSetByParameter = FALSE,
  ) {
    parent::__construct($entityType, $storage);
  }

  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $default = $container->getParameter('graph.default_connection');

    return new static(
      entityType: $entity_type,
      storage: $container->get('entity_type.manager')->getStorage($entity_type->id()),
      connections: $container->get(GraphConnections::class),
      sources: $container->get(GraphSources::class),
      formBuilder: $container->get('form_builder'),
      configFactory: $container->get('config.factory'),
      defaultConnection: \is_string($default) ? $default : NULL,
      defaultSetByParameter: $container->getParameter('graph.default_set_by_parameter') === TRUE,
    );
  }

  /**
   * @return array<string, mixed>
   *   The header cells.
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Graph'),
      'stored' => $this->t('Stored in'),
      'sources' => $this->t('Sources'),
      'updates' => $this->t('Kept up to date'),
    ] + parent::buildHeader();
  }

  /**
   * @return array<string, mixed>
   *   The row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    \assert($entity instanceof Graph);

    return [
      'label' => $entity->label(),
      'stored' => $this->stored($entity),
      // Each source label is escaped once, here, or is already markup.
      'sources' => ['data' => ['#markup' => \implode(', ', \array_map($this->sourceLabel(...), $entity->sources()))]],
      'updates' => $this->updates($entity),
    ] + parent::buildRow($entity);
  }

  /**
   * @return array<string, mixed>
   *   The form of the Graphs page.
   */
  public function render(): array {
    return $this->formBuilder->getForm($this);
  }

  public function getFormId(): string {
    return 'graph_list';
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $graphs = $this->load();
    $chosen = $this->configFactory->get('graph.settings')->get('default-graph');
    $chosen = \is_string($chosen) && $chosen !== '' ? $chosen : NULL;
    if ($chosen !== NULL && !isset($graphs[$chosen])) {
      $this->messenger()->addWarning($this->t('The graph %graph was chosen as the default graph, but the graph is no longer there: choose another.', ['%graph' => $chosen]));
    }

    // The graph label is in the radio column header (radioColumn).
    $header = $this->buildHeader();
    unset($header['label']);
    $form['default-graph'] = [
      '#type' => 'table',
      '#header' => $header,
      '#empty' => $this->t('There are no @label yet.', ['@label' => $this->entityType->getPluralLabel()]),
      '#tableselect' => TRUE,
      '#multiple' => FALSE,
      '#after_build' => [[self::class, 'radioColumn']],
      '#default_value' => $chosen !== NULL && isset($graphs[$chosen]) ? $chosen : NULL,
      '#attached' => ['library' => ['graph/default']],
    ];
    foreach ($graphs as $id => $graph) {
      \assert($graph instanceof Graph);
      $stored = $this->stored($graph);
      $form['default-graph'][$id] = [
        // The radio label, which radioColumn adds once the radio has an id.
        'name' => [],
        '#graph_label' => (string) $graph->label(),
        'stored' => $stored instanceof MarkupInterface ? ['#markup' => $stored] : ['#plain_text' => $stored],
        // Each source label is escaped once, here, or is already markup.
        'sources' => ['#markup' => \implode(', ', \array_map($this->sourceLabel(...), $graph->sources()))],
        'updates' => ['#markup' => $this->updates($graph)],
        'operations' => $this->buildOperations($graph),
      ];
    }
    if ($graphs === []) {
      return $form;
    }

    $form['default_help'] = [
      '#type' => 'item',
      '#description' => [
        '#markup' => $this->t('The selected graph is the default graph.') . ' ' . $this->defaultConnectionHelp(),
      ],
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Save'),
        '#button_type' => 'primary',
      ],
    ];

    // Choosing a radio saves the form, the same as Save. The request names no triggering element, so Save is used. The
    // htmx attributes are on the form, not the table. The table would copy the attributes onto each radio, and a radio
    // as the triggering element does not submit. Only the page messages are replaced.
    (new Htmx())
      ->post()
      ->onlyMainContent()
      ->trigger('change')
      ->select('[data-drupal-messages]')
      ->target('[data-drupal-messages], [data-drupal-messages-fallback]')
      ->swap('outerHTML')
      ->applyTo($form);

    return $form;
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $chosen = $form_state->getValue('default-graph');
    $graph = \is_string($chosen) ? ($this->load()[$chosen] ?? NULL) : NULL;
    if ($graph === NULL) {
      return;
    }

    $this->configFactory->getEditable('graph.settings')->set('default-graph', $graph->id())->save();
    $this->messenger()->addStatus($this->t('The default graph is now %graph.', ['%graph' => (string) $graph->label()]));
  }

  /**
   * Sets up the radio column of the graphs table.
   *
   * - Spans the "Graph" header over the radio and graph label columns.
   * - Keeps the radio column as narrow as the radios (graph-default.css).
   * - Uses the graph label as the radio label.
   *
   * @phpstan-param GraphsTable $element
   * @phpstan-return array<string, mixed>
   */
  public static function radioColumn(array $element): array {
    if (($element['#header'][0] ?? NULL) === '') {
      $element['#header'][0] = ['data' => new TranslatableMarkup('Graph'), 'colspan' => 2];
    }
    foreach (Element::children($element) as $id) {
      $element[$id]['select']['#wrapper_attributes']['class'][] = 'graph-default';
      $element[$id]['name'] = (new Pinto\GraphRadioLabel($element[$id]['#graph_label'], $element[$id]['select']['#id']))();
    }
    return $element;
  }

  /**
   * Describes what the default graph is for.
   *
   * The default graph sets the default connection, unless the Settings page or graph.default sets the default
   * connection.
   */
  private function defaultConnectionHelp(): TranslatableMarkup {
    $chosen = $this->configFactory->get('graph.settings')->get('default-connection');
    $settings = Url::fromRoute('graph.settings')->toString();

    return match (TRUE) {
      $this->defaultSetByParameter => $this->t('The default connection, %connection, is set by <code>graph.default</code> in settings.php or a services.yml, so the default graph does not set the default connection.', ['%connection' => $this->defaultConnection ?? '']),
      \is_string($chosen) && $chosen !== '' && $chosen === $this->defaultConnection => $this->t('The default connection, %connection, is chosen on the <a href=":settings">Settings page</a>, so the default graph does not set the default connection.', ['%connection' => $chosen, ':settings' => $settings]),
      default => $this->t("The default connection is the default graph's connection and namespace, unless another connection is chosen on the <a href=\":settings\">Settings page</a>: <code>GraphStoreInterface</code> reads and writes the default connection, for code that names no connection, and the Graph tab reads the default connection.", [':settings' => $settings]),
    };
  }

  /**
   * Describes how a graph is kept up to date.
   */
  private function updates(Graph $graph): TranslatableMarkup {
    return match ($graph->updates()) {
      GraphUpdates::Live => $this->t('When seeded, and as content is saved'),
      GraphUpdates::Seed => $this->t('Only when seeded'),
    };
  }

  /**
   * Gets the label of a source, or the name when the site no longer has the source.
   */
  private function sourceLabel(string $source): string {
    return isset($this->sources->all()[$source])
      ? Html::escape($this->sources->label($source))
      : (string) $this->t('@source (not available)', ['@source' => $source]);
  }

  /**
   * Describes the connection and namespace that store a graph.
   *
   * For example "falkordb (FalkorDB), namespace preview". The result is markup, or a plain connection name for the
   * table to escape.
   */
  private function stored(Graph $graph): TranslatableMarkup|string {
    $connection = $graph->connection();
    $type = $this->connections->adapterType($connection);
    $where = match (TRUE) {
      !\in_array($connection, $this->connections->names(), TRUE) => $this->t('@connection (not in settings.php)', ['@connection' => $connection]),
      $type !== NULL => $this->t('@connection (@adapter)', ['@connection' => $connection, '@adapter' => $type->label]),
      default => $connection,
    };

    return $graph->namespace() === NULL
      ? $where
      : $this->t('@where, namespace @namespace', ['@where' => $where, '@namespace' => $graph->namespace()]);
  }

}
