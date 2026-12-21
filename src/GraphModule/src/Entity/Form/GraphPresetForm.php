<?php

declare(strict_types=1);

namespace Drupal\graph\Entity\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Entity\GraphPreset;
use Drupal\graph\Settings\Conjunction;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphSelectors;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\GraphTabCounts;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Settings\PresetConditions;

/**
 * Adds or edits a Graph tab preset (GraphPreset).
 *
 * The form sets:
 * - the nodes the preset applies to, as conditions on the node props (PresetConditions). Each condition is a property
 *   and a value, shown as a tag in a GraphProps field. The conditions are joined by AND or OR.
 * - the anchors and carriers of each search (Used by, and Uses). Each selector of node props is a table row, with a
 *   GraphProps field that suggests from the facets of the graph sources (GraphFacets), and a column per role.
 * - how far each search follows references.
 * - the layout of the tab (GraphLayout).
 *
 * How the tab and the map are displayed is set in GraphSettingsForm.
 *
 * @internal
 */
final class GraphPresetForm extends EntityForm {

  /**
   * The roles of a selector, one column each, as config keys.
   */
  private const ROLES = [
    'used-by-anchors',
    'used-by-carriers',
    'uses-anchors',
    'uses-carriers',
  ];

  public function __construct(
    protected readonly GraphFacets $facets,
    protected readonly GraphSettings $settings,
  ) {
  }

  /**
   * Prepares a duplicate as a new preset with the settings of the original, and the highest weight.
   */
  protected function prepareEntity(): void {
    parent::prepareEntity();
    $original = $this->preset();
    if ($this->operation !== 'duplicate' || $original->isNew()) {
      return;
    }

    $weights = \array_map(
      static fn (GraphPreset $preset): int => $preset->getWeight(),
      \array_filter($this->entityTypeManager->getStorage('graph_preset')->loadMultiple(), static fn ($preset): bool => $preset instanceof GraphPreset),
    );
    $this->entity = $original->createDuplicate()
      ->set('label', (string) $this->t('Duplicate of @label', ['@label' => $original->label() ?? '']))
      ->set('weight', \max([$original->getWeight(), ...$weights]) + 1);
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $preset = $this->preset();
    $settings = Preset::fromEntity($preset);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#default_value' => $preset->label(),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $preset->id(),
      '#machine_name' => ['exists' => [GraphPreset::class, 'load']],
      '#disabled' => !$preset->isNew(),
    ];

    $form['selection'] = $this->conditions($preset);

    $form['roles'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Anchors and carriers'),
      '#description' => $this->t("Anchors are the ends of a search: the Graph tab lists them (entities, Layout Builder sections, files on disk...) and never looks past them; with Full reach, Used by lists only anchors. Carriers are passed through and shown only in paths. A carrier that is also an anchor is an anchor. Used by and Uses each have their own: media as an anchor of Uses alone, say, lists a page's image and not the image's file, while a file's Used by goes on through the image to its pages. Each row is a selector: each property of a node and the value the property must be, such as <code>type: node, bundle: article</code>. A node must have every property of a row; any one row of a role will do. To add a selector, type a property and a value in the last row, or choose a property, a facet or a value from the suggestions, then Add. A selector cannot be changed once added: remove the selector and add another. Selectors added and removed are saved with the preset. <code>true</code> and <code>false</code> are booleans and numbers are numbers; quote a value to keep the value a string, as in <code>id: '12'</code>."),
      'selectors' => $this->selectors($settings, $form_state),
    ];

    $form['used-by-reach'] = $this->usedByReach($this->t('Used by shows'), $settings->usedByReach);
    $form['uses-reach'] = $this->usesReach($this->t('Uses shows'), $settings->usesReach);
    $form['used-by-count-reach'] = $this->usedByReach($this->t('Used by counts'), $settings->usedByCountReach);
    $form['uses-count-reach'] = $this->usesReach($this->t('Uses counts'), $settings->usesCountReach);

    $form['tab-counts'] = [
      '#type' => 'radios',
      '#title' => $this->t('Graph tab label'),
      '#description' => $this->t('The counts in the label of the Graph tab on an entity, by the reach of <em>Used by counts</em> and <em>Uses counts</em>. Counts run searches on every page that shows the tab, and the tabs of those pages are not cached.'),
      '#options' => [
        GraphTabCounts::None->value => $this->t('No counts: Graph'),
        GraphTabCounts::Both->value => $this->t('Used by and Uses: Graph (2, 5)'),
        GraphTabCounts::UsedBy->value => $this->t('Used by: Graph (2)'),
        GraphTabCounts::Uses->value => $this->t('Uses: Graph (5)'),
        GraphTabCounts::Total->value => $this->t('Total of Used by and Uses: Graph (7)'),
      ],
      '#default_value' => $settings->tabCounts->value,
    ];

    $form['layout'] = [
      '#type' => 'graph_layout',
      '#title' => $this->t('Layout'),
      '#description' => $this->t('The sections of the Graph tab, top to bottom, each of one or two columns, and the blocks in each column. A block in no column is not shown. The map is the nodes around the entity, by references either way, for users who may view the map; with no map in the layout, the map\'s endpoint answers no request for the preset\'s nodes. How the map is laid out and how many hops the map shows are on the <a href=":settings">settings page</a>, as is whether the Node properties table and the Edge properties tables show. These tables can be placed either way. A column with nothing to show is left out, and so is a section. Without JavaScript, the layout is a line per section, <code>|</code> between the columns and commas between the blocks of a column, such as <code>used-by | uses</code>.', [':settings' => Url::fromRoute('graph.settings')->toString()]),
      '#default_value' => $settings->layout,
      '#notes' => \array_filter([
        GraphTabBlock::NodeProperties->value => $this->settings->nodePropertiesEnabled ? NULL : $this->t('Off in the settings'),
        GraphTabBlock::EdgePropertiesOut->value => $this->settings->edgePropertiesEnabled ? NULL : $this->t('Off in the settings'),
        GraphTabBlock::EdgePropertiesIn->value => $this->settings->edgePropertiesEnabled ? NULL : $this->t('Off in the settings'),
      ]),
    ];

    return $form;
  }

  /**
   * Validates the selectors table.
   *
   * Each selector in the table must have a role checked. A new selector, when given, must have a role, and must not
   * already be in the table. The GraphProps field checks the conditions and the pairs of the new selector.
   *
   * @phpstan-param array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValue('selectors');
    $values = \is_array($values) ? $values : [];
    foreach (self::selectorRows($form_state) as $key => ['props' => $props]) {
      if (!self::hasRole($values[$key] ?? NULL)) {
        $form_state->setErrorByName("selectors][{$key}", $this->t('%selector needs a role checked, or removing.', ['%selector' => GraphSelectors::format(Filter\Selector::ofProps($props))]));
      }
    }

    $new = $values['new'] ?? NULL;
    $hasRole = self::hasRole($new);
    try {
      $selector = self::rowSelector(\is_array($new) ? $new : []);
    }
    catch (\InvalidArgumentException $e) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('The properties are not a selector: @error', ['@error' => $e->getMessage()]));
      $selector = NULL;
    }
    if ($selector === NULL && $hasRole) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('A selector with a role checked needs a property and a value, such as %example.', ['%example' => 'type: node']));
    }
    elseif ($selector !== NULL && !$hasRole) {
      $form_state->setErrorByName('selectors][new', $this->t('%selector needs a role checked.', ['%selector' => GraphSelectors::format($selector)]));
    }
    elseif ($selector !== NULL && \array_key_exists(self::optionKey($selector), self::selectorRows($form_state))) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('%selector is a row already.', ['%selector' => GraphSelectors::format($selector)]));
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    \assert($entity instanceof GraphPreset);
    $label = $form_state->getValue('label');
    $id = $form_state->getValue('id');
    $entity
      ->set('label', \is_string($label) ? $label : '')
      ->set('id', \is_string($id) ? $id : '');
    $conditions = [];
    $pairs = $form_state->getValue('conditions');
    foreach (\is_array($pairs) ? $pairs : [] as $pair) {
      $property = \is_array($pair) ? $pair['property'] ?? NULL : NULL;
      $value = \is_array($pair) ? $pair['value'] ?? NULL : NULL;
      if (!\is_string($property) || !\is_scalar($value)) {
        continue;
      }
      try {
        $conditions[] = Filter\Condition::eq($property, $value);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
    }
    $conjunction = Conjunction::tryFrom(\is_string($form_state->getValue('conjunction')) ? $form_state->getValue('conjunction') : '') ?? Conjunction::And;
    // The form does not edit groups yet, so the saved groups are kept.
    $groups = PresetConditions::fromConfig($entity->get('conditions'))->groups;
    $entity->set('conditions', (new PresetConditions($conditions, $conjunction, $groups))->toConfig());
    $values = $form_state->getValue('selectors');
    foreach (self::ROLES as $role) {
      $entity->set($role, GraphSelectors::toConfig($this->chosen(\is_array($values) ? $values : [], $role, $form_state)));
    }
    foreach (['used-by-reach', 'uses-reach', 'used-by-count-reach', 'uses-count-reach'] as $key) {
      $value = $form_state->getValue($key);
      $entity->set($key, (Bridge\Usage\Reach::tryFrom(\is_string($value) ? $value : '') ?? Bridge\Usage\Reach::Direct)->value);
    }
    $tabCounts = $form_state->getValue('tab-counts');
    $entity->set('tab-counts', (GraphTabCounts::tryFrom(\is_string($tabCounts) ? $tabCounts : '') ?? GraphTabCounts::None)->value);
    $layout = $form_state->getValue('layout');
    $entity->set('layout', ($layout instanceof GraphTabLayout ? $layout : GraphTabLayout::fromConfig($entity->get('layout')))->toConfig());
  }

  /**
   * Builds the choice of how far Used by follows references back, for what Used by shows or counts.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The title of the choice.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $reach
   *   The saved reach.
   *
   * @return array<string, mixed>
   *   A form element.
   */
  private function usedByReach(TranslatableMarkup $title, Bridge\Usage\Reach $reach): array {
    return [
      '#type' => 'radios',
      '#title' => $title,
      '#options' => [
        Bridge\Usage\Reach::Full->value => $this->t('Full reach'),
        Bridge\Usage\Reach::Direct->value => $this->t('Direct users'),
      ],
      Bridge\Usage\Reach::Full->value => ['#description' => $this->t("Every reference, followed back to the anchors: an image's pages, however many references away.")],
      Bridge\Usage\Reach::Direct->value => ['#description' => $this->t("Back through the carriers, then one reference: the page whose paragraph holds the image.")],
      '#default_value' => $reach->value,
    ];
  }

  /**
   * Builds the choice of how far Uses follows references, for what Uses shows or counts.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The title of the choice.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Reach $reach
   *   The saved reach.
   *
   * @return array<string, mixed>
   *   A form element.
   */
  private function usesReach(TranslatableMarkup $title, Bridge\Usage\Reach $reach): array {
    return [
      '#type' => 'radios',
      '#title' => $title,
      '#options' => [
        Bridge\Usage\Reach::Full->value => $this->t('Full reach'),
        Bridge\Usage\Reach::Direct->value => $this->t('Direct uses'),
      ],
      Bridge\Usage\Reach::Full->value => ['#description' => $this->t("Every reference, followed to the anchors: a page's image, and the image's file.")],
      Bridge\Usage\Reach::Direct->value => ['#description' => $this->t("Through the carriers, then one reference: the image, not its file.")],
      '#default_value' => $reach->value,
    ];
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $saved = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved the %preset preset.', ['%preset' => $this->entity->label() ?? '']));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));

    return $saved;
  }

  private function preset(): GraphPreset {
    \assert($this->entity instanceof GraphPreset);

    return $this->entity;
  }

  /**
   * Builds the conditions a node must match for the preset to apply.
   *
   * The fieldset has a choice between every condition and any condition, and a GraphProps field with a tag per
   * condition.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  private function conditions(GraphPreset $preset): array {
    $conditions = PresetConditions::fromConfig($preset->get('conditions'));

    return [
      '#type' => 'fieldset',
      '#title' => $this->t('Conditions'),
      '#description' => $this->t("The nodes the preset suits, by their properties in the graph: each condition a property of a node and the value the property must be, such as <code>type: node</code> or <code>bundle: article</code>. Type a condition, or choose a property, a facet or a value from the suggestions: a facet adds a condition for each of the facet's properties. With no conditions, the preset suits every node. Of the presets that suit a node, the node's is the first on the Presets page. <code>true</code> and <code>false</code> are booleans and numbers are numbers; quote a value to keep the value a string, as in <code>id: '12'</code>."),
      'conjunction' => [
        '#type' => 'radios',
        '#title' => $this->t('A node must meet'),
        '#options' => [
          Conjunction::And->value => $this->t('Every condition (AND)'),
          Conjunction::Or->value => $this->t('Any one condition (OR)'),
        ],
        '#default_value' => $conditions->conjunction->value,
        '#parents' => ['conjunction'],
      ],
      'conditions' => [
        '#type' => 'graph_props',
        '#title' => $this->t('Conditions'),
        '#title_display' => 'invisible',
        '#default_value' => $conditions->toConfig()['conditions'],
        '#placeholder' => 'type: node, bundle: article',
        '#parents' => ['conditions'],
      ],
    ];
  }

  /**
   * Validates the new selector before Add adds the selector as a row.
   *
   * The new selector must be a valid selector, and must not already be in the table.
   *
   * @phpstan-param array<mixed> $form
   */
  public function validateAddSelector(array &$form, FormStateInterface $form_state): void {
    $new = $form_state->getValue(['selectors', 'new']);
    try {
      $selector = self::rowSelector(\is_array($new) ? $new : []);
    }
    catch (\InvalidArgumentException $e) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('The properties are not a selector: @error', ['@error' => $e->getMessage()]));

      return;
    }
    if ($selector === NULL) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('Type a property and a value, such as %example.', ['%example' => 'type: node']));
    }
    elseif (\array_key_exists(self::optionKey($selector), self::selectorRows($form_state))) {
      $form_state->setErrorByName('selectors][new][selector', $this->t('%selector is a row already.', ['%selector' => GraphSelectors::format($selector)]));
    }
  }

  /**
   * Adds the new selector to the selectors table, with the checked roles, and empties the new selector row.
   *
   * The preset is saved only when the form is saved.
   *
   * @phpstan-param array<mixed> $form
   */
  public function addSelector(array &$form, FormStateInterface $form_state): void {
    $new = $form_state->getValue(['selectors', 'new']);
    $new = \is_array($new) ? $new : [];
    $selector = self::rowSelector($new);
    \assert($selector !== NULL);
    $rows = self::selectorRows($form_state);
    $rows[self::optionKey($selector)] = [
      'props' => $selector->props->toArray(),
      'roles' => \array_filter(self::ROLES, static fn (string $role): bool => !empty($new[$role])) |> \array_values(...),
    ];
    $form_state->set('selector_rows', $rows);

    $input = $form_state->getUserInput();
    if (\is_array($input['selectors'] ?? NULL)) {
      unset($input['selectors']['new']);
    }
    $form_state->setUserInput($input);
    $form_state->setRebuild();
  }

  /**
   * Removes the selector of the pressed Remove button from the selectors table.
   *
   * The preset is saved only when the form is saved.
   *
   * @phpstan-param array<mixed> $form
   */
  public function removeSelector(array &$form, FormStateInterface $form_state): void {
    $key = $form_state->getTriggeringElement()['#selector_key'] ?? NULL;
    $rows = self::selectorRows($form_state);
    unset($rows[\is_string($key) ? $key : '']);
    $form_state->set('selector_rows', $rows);
    $form_state->setRebuild();
  }

  /**
   * Returns the selectors table, after Add or Remove.
   *
   * @phpstan-param array<mixed> $form
   * @phpstan-return array<mixed>
   */
  public function selectorsAjax(array &$form): array {
    $roles = $form['roles'] ?? NULL;
    $table = \is_array($roles) ? $roles['selectors'] ?? NULL : NULL;

    return \is_array($table) ? $table : [];
  }

  /**
   * Gets the selectors of the table, one row each.
   *
   * At first, the rows are the preset selectors, in the order the roles first list them. Add and Remove then change the
   * rows.
   *
   * @return array<string, array{props: array<string, bool|int|float|string>, roles: list<string>}>
   *   The props and roles of each selector, keyed by selector key (optionKey()).
   */
  private static function selectorRows(FormStateInterface $form_state): array {
    $stored = $form_state->get('selector_rows');
    $rows = [];
    foreach (\is_array($stored) ? $stored : [] as $key => $row) {
      $props = \is_array($row) && \is_array($row['props'] ?? NULL) ? $row['props'] : [];
      $roles = \is_array($row) && \is_array($row['roles'] ?? NULL) ? $row['roles'] : [];
      $rows[(string) $key] = [
        'props' => \array_filter($props, \is_scalar(...)),
        'roles' => \array_filter(self::ROLES, static fn (string $role): bool => \in_array($role, $roles, TRUE)) |> \array_values(...),
      ];
    }

    return $rows;
  }

  /**
   * Builds the selectors table.
   *
   * Each preset selector is a row with fixed props, a checkbox per role, and a button to remove the selector. A last
   * row adds a selector, with a GraphProps field.
   *
   * @phpstan-return array<int|string, mixed>
   */
  private function selectors(Preset $settings, FormStateInterface $form_state): array {
    $titles = [
      'used-by-anchors' => $this->t('Used by: anchor'),
      'used-by-carriers' => $this->t('Used by: carrier'),
      'uses-anchors' => $this->t('Uses: anchor'),
      'uses-carriers' => $this->t('Uses: carrier'),
    ];
    if ($form_state->get('selector_rows') === NULL) {
      $chosen = [
        'used-by-anchors' => $settings->usedByAnchors,
        'used-by-carriers' => $settings->usedByCarriers,
        'uses-anchors' => $settings->usesAnchors,
        'uses-carriers' => $settings->usesCarriers,
      ];
      $rows = [];
      foreach ($chosen as $role => $roleSelectors) {
        foreach ($roleSelectors as $selector) {
          $rows[self::optionKey($selector)]['props'] = $selector->props->toArray();
          $rows[self::optionKey($selector)]['roles'][] = $role;
        }
      }
      $form_state->set('selector_rows', $rows);
    }

    $ajax = ['callback' => '::selectorsAjax', 'wrapper' => 'graph-preset-selectors'];
    $table = [
      '#type' => 'table',
      '#tree' => TRUE,
      '#header' => [$this->t('Nodes'), ...\array_values($titles), $this->t('Operations')],
      '#sticky' => TRUE,
      '#prefix' => '<div id="graph-preset-selectors">',
      '#suffix' => '</div>',
    ];
    foreach (self::selectorRows($form_state) as $key => ['props' => $props, 'roles' => $roles]) {
      $selector = Filter\Selector::ofProps($props);
      $text = GraphSelectors::format($selector);
      $row = [
        'selector' => [
          '#type' => 'graph_props',
          '#title' => $text,
          '#title_display' => 'invisible',
          '#default_value' => \array_map(static fn (string $property, bool|int|float|string $value): array => ['property' => $property, 'value' => $value], \array_keys($props), $props),
          '#disabled' => TRUE,
          '#description' => $this->facets->find($selector)->last() !== NULL ? $this->facets->selectorLabel($selector) : NULL,
        ],
      ];
      foreach (self::ROLES as $role) {
        $row[$role] = [
          '#type' => 'checkbox',
          '#title' => $this->t('@selector, @role', ['@selector' => $text, '@role' => $titles[$role]]),
          '#title_display' => 'invisible',
          '#default_value' => \in_array($role, $roles, TRUE),
        ];
      }
      $row['remove'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove'),
        '#name' => 'remove-selector-' . $key,
        '#selector_key' => $key,
        '#submit' => ['::removeSelector'],
        '#validate' => [],
        '#limit_validation_errors' => [],
        '#ajax' => $ajax,
        '#attributes' => ['aria-label' => $this->t('Remove @selector', ['@selector' => $text])],
      ];
      // Add the row with +, not by spreading. Spreading renumbers a key with only digits, and a hash can be only digits.
      $table += [$key => $row];
    }

    $new = [
      'selector' => [
        '#type' => 'graph_props',
        '#title' => $this->t('New selector'),
        '#title_display' => 'invisible',
        '#placeholder' => 'type: node, bundle: article',
      ],
    ];
    foreach (self::ROLES as $role) {
      $new[$role] = [
        '#type' => 'checkbox',
        '#title' => $this->t('New selector, @role', ['@role' => $titles[$role]]),
        '#title_display' => 'invisible',
      ];
    }
    $new['add'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add'),
      '#name' => 'add-selector',
      '#submit' => ['::addSelector'],
      '#validate' => ['::validateAddSelector'],
      '#limit_validation_errors' => [['selectors', 'new']],
      '#ajax' => $ajax,
    ];

    return $table + ['new' => $new];
  }

  /**
   * Gets the selectors chosen for a role in the selectors table, in row order.
   *
   * These are the table selectors with the role checked, then the new selector, when the role is checked for the new
   * selector.
   *
   * @param array<mixed> $values
   *   The table values.
   * @param string $role
   *   The role, one of ROLES.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, which contains the table selectors.
   *
   * @phpstan-return list<\Dpi\Graph\Filter\Selector>
   */
  private function chosen(array $values, string $role, FormStateInterface $form_state): array {
    $selectors = [];
    foreach (self::selectorRows($form_state) as $key => ['props' => $props]) {
      $row = $values[$key] ?? NULL;
      if (\is_array($row) && !empty($row[$role])) {
        $selectors[] = Filter\Selector::ofProps($props);
      }
    }
    $new = $values['new'] ?? NULL;
    if (\is_array($new) && !empty($new[$role])) {
      try {
        $selector = self::rowSelector($new);
      }
      catch (\InvalidArgumentException) {
        $selector = NULL;
      }
      if ($selector !== NULL) {
        $selectors[] = $selector;
      }
    }

    return $selectors;
  }

  /**
   * Checks whether a row of the selectors table has a role checked.
   */
  private static function hasRole(mixed $row): bool {
    return \is_array($row) && \array_any(self::ROLES, static fn (string $role): bool => !empty($row[$role]));
  }

  /**
   * Gets the selector of the new selector row, from the pairs in the GraphProps field of the row.
   *
   * NULL is returned when the field is empty.
   *
   * @param array<mixed> $row
   *   The row values.
   *
   * @throws \InvalidArgumentException
   *   When a property is in two pairs, or the pairs are not a valid selector.
   */
  private static function rowSelector(array $row): ?Filter\Selector {
    $props = [];
    foreach (\is_array($row['selector'] ?? NULL) ? $row['selector'] : [] as $pair) {
      $property = \is_array($pair) ? $pair['property'] ?? NULL : NULL;
      $value = \is_array($pair) ? $pair['value'] ?? NULL : NULL;
      if (!\is_string($property) || !\is_scalar($value)) {
        continue;
      }
      if (\array_key_exists($property, $props)) {
        throw new \InvalidArgumentException(\sprintf('The property %s is in two pairs.', $property));
      }
      $props[$property] = $value;
    }

    return $props === [] ? NULL : Filter\Selector::ofProps($props);
  }

  /**
   * Gets the key of a selector row.
   *
   * The key is a hash, as the selector text can contain characters an element name cannot.
   */
  public static function optionKey(Filter\Selector $selector): string {
    return \hash('xxh128', $selector->key());
  }

}
