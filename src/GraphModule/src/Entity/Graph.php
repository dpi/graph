<?php

declare(strict_types=1);

namespace Drupal\graph\Entity;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Entity\Form\GraphForm;
use Drupal\graph\Entity\ListBuilder\GraphListBuilder;
use Drupal\graph\Sync\GraphUpdates;

/**
 * Defines a graph: where the graph is stored, the sources, and the features.
 *
 * A graph stores:
 * - where the graph is stored: a connection, and a namespace of that connection.
 * - the sources, each by #[AsGraphSource] name.
 * - the features the graph enables.
 * - how the graph is kept up to date.
 */
#[ConfigEntityType(
  id: 'graph',
  label: new TranslatableMarkup('Graph'),
  label_collection: new TranslatableMarkup('Graphs'),
  label_singular: new TranslatableMarkup('graph'),
  label_plural: new TranslatableMarkup('graphs'),
  config_prefix: 'graph',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => GraphListBuilder::class,
    'form' => [
      'add' => GraphForm::class,
      'edit' => GraphForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'collection' => '/admin/config/graph/graphs',
    'add-form' => '/admin/config/graph/graphs/add',
    'edit-form' => '/admin/config/graph/graphs/{graph}',
    'delete-form' => '/admin/config/graph/graphs/{graph}/delete',
  ],
  admin_permission: 'administer graph',
  label_count: [
    'singular' => '@count graph',
    'plural' => '@count graphs',
  ],
  config_export: [
    'id',
    'label',
    'connection',
    'namespace',
    'sources',
    'listeners',
    'entities',
    'source-settings',
    'updates',
  ],
)]
final class Graph extends ConfigEntityBase {

  /**
   * The machine name.
   */
  protected ?string $id = NULL;

  /**
   * The name site builders see.
   */
  protected ?string $label = NULL;

  /**
   * The name of the connection that stores the graph (graph.connections param).
   */
  protected string $connection = '';

  /**
   * The namespace of the connection that stores the graph.
   *
   * NULL uses the namespace of the connection: the namespace chosen on the Connections page,
   * otherwise uses the default namespace of the connection.
   */
  protected ?string $namespace = NULL;

  /**
   * The source names.
   *
   * @var list<string>
   */
  protected array $sources = [];

  /**
   * The ids of the features the graph enables.
   *
   * NULL until saved, for the features enabled by default (EntityGraphListenersPass::enabledByDefault()).
   *
   * @var list<string>|null
   */
  protected ?array $listeners = NULL;

  /**
   * The entity settings of the graph, as an array (EntitySettings::toArray()).
   *
   * An empty array means the default settings. The current and future states are then recorded.
   *
   * @var array<string, mixed>
   */
  protected array $entities = [];

  /**
   * How the graph is kept up to date, a GraphUpdates enum value.
   */
  protected string $updates = GraphUpdates::Seed->value;

  /**
   * Sets the default of the source settings.
   *
   * The source settings (`source-settings`) are the settings of the sources of the graph, as arrays by source name. A
   * source in the array replaces the default settings of the source for the graph. A source that is not in the array
   * uses the default settings. GraphSourceSettings reads and sets the source settings as objects.
   *
   * @phpstan-param array<string, mixed> $values
   * @phpstan-param string $entity_type
   */
  public function __construct(array $values, $entity_type) {
    parent::__construct($values + ['source-settings' => []], $entity_type);
  }

  public function connection(): string {
    return $this->connection;
  }

  public function namespace(): ?string {
    return $this->namespace;
  }

  /**
   * @phpstan-return list<string>
   */
  public function sources(): array {
    return $this->sources;
  }

  /**
   * Checks whether the graph has a source, by source name.
   */
  public function hasSource(string $source): bool {
    return \in_array($source, $this->sources, TRUE);
  }

  /**
   * @return list<string>
   *   The ids of the features the graph enables.
   */
  public function listeners(): array {
    return $this->listeners ?? Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault();
  }

  /**
   * @param list<string> $listeners
   *   The ids of the features the graph enables.
   */
  public function setListeners(array $listeners): static {
    $this->listeners = \array_unique($listeners) |> \array_values(...);

    return $this;
  }

  /**
   * Gets the entity settings of the graph.
   */
  public function entitySettings(): Bridge\Source\EntitySettings {
    return Bridge\Source\EntitySettings::fromArray($this->entities);
  }

  public function setEntitySettings(Bridge\Source\EntitySettings $settings): static {
    $this->entities = $settings->toArray();

    return $this;
  }

  public function updates(): GraphUpdates {
    return GraphUpdates::tryFrom($this->updates) ?? GraphUpdates::Seed;
  }

  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    // When no features are set, save the features enabled by default.
    $this->listeners ??= Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault();
    // When nothing is set, save the defaults.
    $this->entities = $this->entitySettings()->toArray();
  }

  /**
   * @phpstan-param list<string> $sources
   */
  public function setSources(array $sources): static {
    $this->sources = \array_unique($sources) |> \array_values(...);

    return $this;
  }

}
