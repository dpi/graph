<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\graph\Settings\GraphSourceSettings;

/**
 * Shows the Entities page, where the entity settings are edited.
 *
 * The page is a table with a row per setting. The first column has the default entity settings, which apply to every
 * graph. Each graph has a column, and can be customised with entity settings that replace the default entity settings.
 *
 * @internal
 */
final class GraphEntitiesForm extends FormBase {

  /**
   * The key of the table row that has the box that customises each graph.
   */
  private const CUSTOMISE = 'customise_row';

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly GraphSourceSettings $sourceSettings,
  ) {
  }

  public function getFormId(): string {
    return 'graph_entities';
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $graphs = $this->graphs();
    $default = $this->sourceSettings->default(Bridge\Source\EntityGraphSource::class);

    // The checkbox columns come first, then the setting column.
    $form['revisions'] = [
      '#type' => 'table',
      '#caption' => $this->t('Revisions'),
      '#header' => [
        'default' => $this->t('Default'),
        ...\array_map(static fn (Graph $graph): string => (string) ($graph->label() ?? $graph->id()), $graphs),
        'option' => $this->t('Revision'),
      ],
    ];

    // The first row has the box that customises each graph.
    $rows = [];
    $customised = [];
    $rows[self::CUSTOMISE]['default'] = [];
    foreach ($graphs as $graphId => $graph) {
      $customised[$graphId] = $this->sourceSettings->of($graph, Bridge\Source\EntityGraphSource::class);
      $rows[self::CUSTOMISE][$graphId] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Customise the entity settings of %graph', ['%graph' => $graph->label() ?? $graphId]),
        '#title_display' => 'invisible',
        '#default_value' => $customised[$graphId] !== NULL,
        '#parents' => ['graphs', $graphId, 'override'],
      ];
    }
    $rows[self::CUSTOMISE]['option'] = $this->labelled(
      $this->t('Customise'),
      $this->t('The entity settings chosen for a customised graph replace the default entity settings for the graph.'),
    );

    foreach (Bridge\Revision\RevisionState::cases() as $state) {
      // Current is always recorded, so the box is checked and cannot be unchecked.
      $locked = $state === Bridge\Revision\RevisionState::Current;
      $rows[$state->value]['default'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('%option by default', ['%option' => GraphRevisions::label($state)]),
        '#title_display' => 'invisible',
        '#default_value' => $locked || $default->records($state),
        '#disabled' => $locked,
        '#parents' => ['revisions', $state->value],
      ];
      foreach ($graphs as $graphId => $graph) {
        $rows[$state->value][$graphId] = [
          '#type' => 'checkbox',
          '#title' => $this->t('%option for %graph', ['%option' => GraphRevisions::label($state), '%graph' => $graph->label() ?? $graphId]),
          '#title_display' => 'invisible',
          '#default_value' => $locked || ($customised[$graphId] ?? $default)->records($state),
          '#disabled' => $locked,
          '#parents' => ['graphs', $graphId, 'revisions', $state->value],
          // The box of a graph that is not customised cannot be changed.
          '#states' => $locked ? [] : [
            'disabled' => [':input[name="graphs[' . $graphId . '][override]"]' => ['checked' => FALSE]],
          ],
        ];
      }
      $rows[$state->value]['option'] = $this->labelled(GraphRevisions::label($state), GraphRevisions::description($state));
    }
    $form['revisions'] += $rows;
    $form['revisions_help'] = [
      '#type' => 'item',
      '#description' => $this->t('The revisions of each entity the graph records. The default applies to every graph that is not customised. Current is always recorded. An entity that is not published has no current revision. A revision of an embedded entity, such as a paragraph, gets the states of the host revisions that use the embedded revision. Recording past revisions reads every revision of every entity, which makes seeding slower on a site with long histories. Seed the graph again after saving.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];

    // Changing a checkbox submits the form, the same as the Save button. The messages in the response replace the
    // messages on the page, the same as on the Features page.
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
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $graphs = $this->graphs();
    $before = \array_map($this->used(...), $graphs);

    $changed = FALSE;
    $default = self::chosen($form_state->getValue('revisions'));
    if ($default->revisions->values() !== $this->sourceSettings->default(Bridge\Source\EntityGraphSource::class)->revisions->values()) {
      $this->sourceSettings->setDefault(Bridge\Source\EntityGraphSource::class, $default);
      $changed = TRUE;
    }
    foreach ($graphs as $graphId => $graph) {
      $values = $form_state->getValue(['graphs', $graphId]);
      $values = \is_array($values) ? $values : [];
      $settings = empty($values['override']) ? NULL : self::chosen($values['revisions'] ?? []);
      if ($settings?->revisions->values() !== $this->sourceSettings->of($graph, Bridge\Source\EntityGraphSource::class)?->revisions->values()) {
        $this->sourceSettings->set($graph, Bridge\Source\EntityGraphSource::class, $settings)->save();
        $changed = TRUE;
      }
    }

    // Say what each graph records now, whether the default or the graph changed.
    foreach ($graphs as $graphId => $graph) {
      $after = $this->used($graph);
      $label = $graph->label() ?? $graphId;
      foreach (Bridge\Revision\RevisionState::cases() as $state) {
        if ($after->records($state) && !$before[$graphId]->records($state)) {
          $this->messenger()->addStatus($this->t('%graph now records %state revisions.', ['%graph' => $label, '%state' => GraphRevisions::label($state)]));
        }
        elseif (!$after->records($state) && $before[$graphId]->records($state)) {
          $this->messenger()->addStatus($this->t('%graph no longer records %state revisions.', ['%graph' => $label, '%state' => GraphRevisions::label($state)]));
        }
      }
    }

    // The container keeps the graphs as built until the next rebuild.
    if ($changed) {
      $this->messenger()->addWarning($this->t('Rebuild the graph with <code>dr graph:seed</code> so that it reflects these changes.'));
    }
    else {
      $this->messenger()->addStatus($this->t('The configuration options have been saved.'));
    }
  }

  /**
   * Gets the entity settings that a graph uses: the entity settings of the graph, or else the default.
   */
  private function used(Graph $graph): Bridge\Source\EntitySettings {
    return $this->sourceSettings->of($graph, Bridge\Source\EntityGraphSource::class) ?? $this->sourceSettings->default(Bridge\Source\EntityGraphSource::class);
  }

  /**
   * Gets the entity settings with the revision states that are checked in the submitted checkboxes, keyed by state.
   */
  private static function chosen(mixed $value): Bridge\Source\EntitySettings {
    return new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::fromValues(\array_keys(\array_filter(\is_array($value) ? $value : []))));
  }

  /**
   * Builds a label above a description, for a cell of the table.
   *
   * @phpstan-return array<string, mixed>
   */
  private function labelled(\Stringable $label, \Stringable $description): array {
    return [
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['form-item__label']],
        'text' => ['#plain_text' => (string) $label],
      ],
      'description' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['form-item__description']],
        'text' => ['#plain_text' => (string) $description],
      ],
    ];
  }

  /**
   * @return array<string, \Drupal\graph\Entity\Graph>
   *   The graphs, keyed by id, sorted by label, the same as on the Graphs page.
   */
  private function graphs(): array {
    $graphs = [];
    foreach ($this->entityTypeManager->getStorage('graph')->loadMultiple() as $id => $graph) {
      if ($graph instanceof Graph) {
        $graphs[(string) $id] = $graph;
      }
    }
    \uasort($graphs, [Graph::class, 'sort']);

    return $graphs;
  }

}
