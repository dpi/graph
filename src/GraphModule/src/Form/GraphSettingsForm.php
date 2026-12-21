<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphButtonStyle;
use Drupal\graph\Settings\GraphConnections;
use Drupal\graph\Settings\GraphMapLayout;
use Drupal\graph\Settings\GraphProfiling;
use Drupal\graph\Settings\GraphSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * Edits the graph settings (graph.settings).
 *
 * The settings are in groups: General, the base URLs, the Graph tab and the map.
 *
 * Whether the UI is enabled, and the default connection, are built into the container (GraphUiPass,
 * GraphServiceProvider). Saving a choice rebuilds the container (GraphConnectionsSubscriber). When a container
 * parameter sets either setting, the choice is not available here.
 *
 * @internal
 */
final class GraphSettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    protected readonly GraphSettings $settings,
    protected readonly GraphConnections $connections,
    #[Autowire('%graph.default_connection%')]
    protected readonly ?string $default = NULL,
    #[Autowire('%graph.default_set_by_parameter%')]
    protected readonly bool $defaultSetByParameter = FALSE,
    #[Autowire('%graph.ui_set_by_parameter%')]
    protected readonly bool $uiSetByParameter = FALSE,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  public function getFormId(): string {
    return 'graph_settings';
  }

  /**
   * @phpstan-return list<string>
   */
  protected function getEditableConfigNames(): array {
    return ['graph.settings'];
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General'),
      '#open' => TRUE,
    ];
    $form['general']['ui'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable the UI'),
      '#description' => $this->uiSetByParameter
        ? $this->t('Disabled by the <code>graph.ui</code> container parameter, which overrides this setting.')
        : $this->t("The Graph tab of each entity, its Graph operation, a graph node's page and the map. Does not affect site builder configuration, such as these settings pages."),
      '#disabled' => $this->uiSetByParameter,
    ];
    // A container parameter overrides the setting, so the disabled field saves nothing.
    if ($this->uiSetByParameter) {
      $form['general']['ui']['#default_value'] = $this->settings->uiEnabled;
    }
    else {
      $form['general']['ui']['#config_target'] = 'graph.settings:ui';
    }

    $form['general']['default-connection'] = $this->defaultConnection();

    // One field for each base URL, and an empty field to add another. Add another adds one more field.
    $count = $form_state->get('base_url_count');
    if (!\is_int($count)) {
      $count = \count($this->settings->baseUrls) + 1;
      $form_state->set('base_url_count', $count);
    }

    $form['base-urls'] = [
      '#type' => 'details',
      '#title' => $this->t('Base URLs'),
      '#open' => TRUE,
      '#description' => $this->t('Other URLs the site is reached at, such as <code>https://example.com/</code>, besides the one it makes links with (@own). Every page has a URL on each, and a link in text to any of them leads to the page. Empty a field to remove its URL. Rebuild the graph after saving.', ['@own' => $this->getRequest()->getSchemeAndHttpHost() . $this->getRequest()->getBasePath() . '/']),
      '#tree' => TRUE,
      '#config_target' => ConfigTarget::fromString('graph.settings:base-urls', toConfig: self::class . '::baseUrlsToConfig'),
      '#prefix' => '<div id="graph-base-urls">',
      '#suffix' => '</div>',
    ];
    for ($i = 0; $i < $count; $i++) {
      $form['base-urls'][$i] = [
        '#type' => 'url',
        '#title' => $this->t('Base URL @n', ['@n' => $i + 1]),
        '#title_display' => 'invisible',
        '#placeholder' => 'https://example.com/',
        '#default_value' => $this->settings->baseUrls[$i] ?? '',
      ];
    }
    $form['base-urls']['add'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add another'),
      '#submit' => ['::addBaseUrl'],
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => '::baseUrlsAjax',
        'wrapper' => 'graph-base-urls',
      ],
    ];

    $form['tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Graph tab'),
      '#description' => $this->t('What the Graph tab lists is on the <a href=":presets">Presets page</a>.', [':presets' => Url::fromRoute('entity.graph_preset.collection')->toString()]),
      '#open' => TRUE,
    ];
    $form['tab']['profiling'] = [
      '#type' => 'radios',
      '#title' => $this->t('Profiling'),
      '#description' => $this->t('What the Graph tab shows of its queries. The store reports its own figures, the time it spent loading the graph, how many nodes and edges it read and whether its cache was used, only for the SQL, Valkey and LadybugDB stores.'),
      '#options' => [
        GraphProfiling::Off->value => $this->t('None'),
        GraphProfiling::Totals->value => $this->t('Totals: how long each section took'),
        GraphProfiling::Timings->value => $this->t('Totals, and the timings of the search and of each row'),
        GraphProfiling::Store->value => $this->t("Totals and timings, with the store's own figures"),
      ],
      '#config_target' => 'graph.settings:profiling',
    ];
    $form['tab']['tab-count-badges'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the counts of the Graph tab as badges'),
      '#description' => $this->t("The counts in the label of an entity's Graph tab, for a preset whose <em>Graph tab label</em> has counts, as a circle with the number in, not in brackets. Disabled, the label is <em>Graph (2, 5)</em>."),
      '#config_target' => 'graph.settings:tab-count-badges',
    ];
    $form['tab']['list-missing-entities'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('List missing entities'),
      '#description' => $this->t('Lists references to entities that no longer exist, such as a deleted media item, by entity type and id, for example <em>Media 12 (missing)</em>. Disabled, these references are counted as not listed.'),
      '#config_target' => 'graph.settings:list-missing-entities',
    ];
    $form['tab']['node-properties'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Node properties'),
      '#description' => $this->t("A table of the node's properties, as the graph stores them, under Uses. Disabled, the Graph tab has no Node properties table."),
      '#config_target' => 'graph.settings:node-properties',
    ];
    $form['tab']['edge-properties'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Edge properties'),
      '#description' => $this->t('The tables of the edges out of the node and into the node, with the properties of each edge, as the graph stores them. Disabled, the Graph tab has no Edge properties tables.'),
      '#config_target' => 'graph.settings:edge-properties',
    ];

    $form['map'] = [
      '#type' => 'details',
      '#title' => $this->t('Map'),
      '#description' => $this->t('The map at the top of the Graph tab. Whether the Graph tab shows the map is on the <a href=":presets">Presets page</a>.', [':presets' => Url::fromRoute('entity.graph_preset.collection')->toString()]),
      '#open' => TRUE,
    ];
    $form['map']['neighborhood'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];
    $form['map']['neighborhood']['layout'] = [
      '#type' => 'radios',
      '#title' => $this->t('Layout'),
      '#options' => [
        GraphMapLayout::ForceAtlas2->value => $this->t('Force-directed (ForceAtlas2)'),
        GraphMapLayout::Clusters->value => $this->t('Clusters (ForceAtlas2, LinLog mode)'),
        GraphMapLayout::Kinds->value => $this->t('Grouped by kind'),
        GraphMapLayout::Circle->value => $this->t('Circle'),
      ],
      GraphMapLayout::ForceAtlas2->value => ['#description' => $this->t('Linked nodes near each other, the rest pushed apart.')],
      GraphMapLayout::Clusters->value => ['#description' => $this->t('Tighter clusters of what is linked, further apart.')],
      GraphMapLayout::Kinds->value => ['#description' => $this->t('A circle of the nodes of each kind (content, media, URLs...), packed together.')],
      GraphMapLayout::Circle->value => ['#description' => $this->t('Every node on one circle.')],
      '#config_target' => 'graph.settings:neighborhood.layout',
    ];
    $form['map']['neighborhood']['hops'] = [
      '#type' => 'number',
      '#title' => $this->t('Hops shown at first'),
      '#min' => 1,
      '#max' => GraphSettings::NEIGHBORHOOD_MAX_HOPS,
      '#config_target' => 'graph.settings:neighborhood.hops',
    ];
    $form['map']['neighborhood']['buttons']['expand']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Expand'),
      '#description' => $this->t('The Expand button, which loads more hops around the node of the page: on a large graph, each Expand can load many nodes at once, and be slow. Disabled, clicking a node still loads more around the node.'),
      '#config_target' => 'graph.settings:neighborhood.buttons.expand.enabled',
    ];
    $form['map']['neighborhood']['expand'] = [
      '#type' => 'number',
      '#title' => $this->t('Hops added by each Expand'),
      '#description' => $this->t('The map shows at most @max nodes.', ['@max' => GraphSettings::NEIGHBORHOOD_MAX_NODES]),
      '#min' => 1,
      '#max' => GraphSettings::NEIGHBORHOOD_MAX_HOPS,
      '#config_target' => 'graph.settings:neighborhood.expand',
    ];
    $form['map']['neighborhood']['soft-navigation'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Soft navigation'),
      '#description' => $this->t("Ctrl or Cmd and click on a node opens the node's graph in place: the page around the map is replaced and the address bar updated, and the map is redrawn around the node, without loading a new page. Going back or forward loads the page. Disabled, the node's graph loads as a new page."),
      '#config_target' => 'graph.settings:neighborhood.soft-navigation',
    ];
    $form['map']['button-style'] = [
      '#type' => 'radios',
      '#title' => $this->t('Button style'),
      '#description' => $this->t("How the map's buttons show what they do. Hold Ctrl (Cmd on a Mac) to see each button's label and keyboard shortcut."),
      '#options' => [
        GraphButtonStyle::IconText->value => $this->t('Icon and text'),
        GraphButtonStyle::Icon->value => $this->t('Icon'),
        GraphButtonStyle::Text->value => $this->t('Text'),
      ],
      '#config_target' => 'graph.settings:button-style',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Builds the default connection field.
   *
   * The options are the connection of the default graph, the default, or a connection.
   *
   * @return array<string, mixed>
   *   The field.
   */
  private function defaultConnection(): array {
    $chosen = $this->config('graph.settings')->get('default-connection');
    $chosen = \is_string($chosen) && $chosen !== '' ? $chosen : NULL;
    if (!$this->defaultSetByParameter && $chosen !== NULL && !\in_array($chosen, $this->connections->names(), TRUE)) {
      $this->messenger()->addWarning($this->t("The connection %chosen was chosen as the default connection, but the connection is no longer set up: the default graph's is used instead.", ['%chosen' => $chosen]));
      $chosen = NULL;
    }

    $id = $this->config('graph.settings')->get('default-graph');
    $graph = \is_string($id) && $id !== '' ? $this->configFactory()->get('graph.graph.' . $id) : NULL;
    $connection = $graph?->get('connection');
    $label = $graph?->get('label');
    $graphs = Url::fromRoute('entity.graph.collection')->toString();
    $dynamic = match (TRUE) {
      !\is_string($id) || !\is_string($connection) || $connection === '' => $this->t("The default graph's: there is no default graph, so the first connection, @first", ['@first' => $this->connections->names()[0]]),
      default => $this->t("The default graph's: @connection, of @graph", ['@connection' => $connection, '@graph' => \is_string($label) ? $label : $id]),
    };

    return [
      '#type' => 'select',
      '#title' => $this->t('Default connection'),
      // A container parameter overrides the setting, so the disabled field saves nothing.
      ...($this->defaultSetByParameter ? [] : ['#config_target' => ConfigTarget::fromString('graph.settings:default-connection', toConfig: self::class . '::connectionToConfig')]),
      '#options' => ['' => $dynamic] + \array_combine($this->connections->names(), $this->connections->names()),
      '#default_value' => $this->defaultSetByParameter ? $this->default : $chosen ?? '',
      '#disabled' => $this->defaultSetByParameter,
      '#description' => ($this->defaultSetByParameter
        ? $this->t('The default connection, %default, is set by <code>graph.default</code> in settings.php or a services.yml, so the default connection cannot be chosen here.', ['%default' => $this->default ?? $this->connections->names()[0]])
        : $this->t('By default, the default graph\'s connection and namespace (chosen on the <a href=":graphs">Graphs page</a>); another connection is used in the namespace chosen for the connection on the Connections page.', [':graphs' => $graphs]))
        . ' ' . $this->t('The default connection is for code and API use: <code>GraphStoreInterface</code> reads and writes the default connection, for code that names no connection, and the Graph tab reads the default connection. Each graph is stored in the connection the graph names, whatever the default.'),
    ];
  }

  /**
   * Adds a field for one more base URL.
   *
   * @phpstan-param array<mixed> $form
   */
  public function addBaseUrl(array &$form, FormStateInterface $form_state): void {
    $count = $form_state->get('base_url_count');
    $form_state->set('base_url_count', (\is_int($count) ? $count : 0) + 1);
    $form_state->setRebuild();
  }

  /**
   * @phpstan-param array<mixed> $form
   *
   * @return array<mixed>
   *   The base URLs, rebuilt with one more field.
   */
  public function baseUrlsAjax(array &$form): array {
    return \is_array($form['base-urls'] ?? NULL) ? $form['base-urls'] : [];
  }

  /**
   * Validates that each base URL is an absolute http or https URL.
   *
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (self::urls($form_state->getValue('base-urls')) as $i => $url) {
      // Parse the URL the same way as a browser (the URL Standard). An http or https URL without a host does not parse.
      if (!\in_array(WhatWgUrl::parse($url)?->getScheme(), ['http', 'https'], TRUE)) {
        $form_state->setErrorByName("base-urls][{$i}", $this->t('%url is not an absolute http or https URL.', ['%url' => $url]));
      }
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * Converts the default connection field value to the stored value.
   *
   * The empty option stores NULL, which is the connection of the default graph.
   */
  public static function connectionToConfig(mixed $value): ?string {
    return \is_string($value) && $value !== '' ? $value : NULL;
  }

  /**
   * Converts the base URL field values to the stored list.
   *
   * @return list<string>
   *   The URLs that are not empty, trimmed.
   */
  public static function baseUrlsToConfig(mixed $value): array {
    return \array_values(self::urls($value));
  }

  /**
   * Gets the base URL fields that are not empty.
   *
   * @return array<int, string>
   *   The URLs, trimmed, keyed by field index.
   */
  private static function urls(mixed $value): array {
    $urls = [];
    foreach (\is_array($value) ? $value : [] as $i => $url) {
      if (\is_int($i) && \is_string($url) && \trim($url) !== '') {
        $urls[$i] = \trim($url);
      }
    }
    return $urls;
  }

}
