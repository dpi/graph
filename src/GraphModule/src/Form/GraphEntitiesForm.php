<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphRevisions;

/**
 * Shows the Entities page, where the entity settings of each graph are edited.
 *
 * @internal
 */
final class GraphEntitiesForm extends FormBase {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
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
    if ($graphs === []) {
      $this->messenger()->addWarning($this->t('Entity settings are set per graph. <a href=":add">Add a graph</a> to continue.', [
        ':add' => Url::fromRoute('entity.graph.add_form')->toString(),
      ]));
    }

    $rows = [];
    foreach (Bridge\Revision\RevisionState::cases() as $state) {
      $rows[$state->value] = [
        'label' => GraphRevisions::label($state),
        'description' => GraphRevisions::description($state),
        'checked' => static fn (Graph $graph): bool => $graph->entitySettings()->records($state),
        'locked' => $state === Bridge\Revision\RevisionState::Current,
      ];
    }
    $form['revisions'] = $this->matrix($graphs, $this->t('Revisions'), $this->t('Revision'), $rows);
    $form['revisions_help'] = [
      '#type' => 'item',
      '#description' => $this->t('The revisions of each entity the graph records. Current is always recorded. An entity that is not published has no current revision. A revision of an embedded entity, such as a paragraph, gets the states of the host revisions that use the embedded revision. Recording past revisions reads every revision of every entity, which makes seeding slower on a site with long histories. Seed the graph again after saving.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
      '#access' => $graphs !== [],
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
    $checked = (array) $form_state->getValue('revisions');
    $changed = FALSE;
    foreach ($this->graphs() as $graphId => $graph) {
      $before = $graph->entitySettings();
      $states = [];
      foreach (Bridge\Revision\RevisionState::cases() as $state) {
        $row = $checked[$state->value] ?? [];
        if (\is_array($row) && !empty($row[$graphId])) {
          $states[] = $state;
        }
      }
      $after = Bridge\Source\EntitySettings::of(Bridge\Revision\RevisionStates::of(...$states));
      if ($after->toArray() === $before->toArray()) {
        continue;
      }

      $label = $graph->label() ?? $graphId;
      foreach (Bridge\Revision\RevisionState::cases() as $state) {
        if ($after->records($state) && !$before->records($state)) {
          $this->messenger()->addStatus($this->t('%graph now records %state revisions.', ['%graph' => $label, '%state' => GraphRevisions::label($state)]));
        }
        elseif (!$after->records($state) && $before->records($state)) {
          $this->messenger()->addStatus($this->t('%graph no longer records %state revisions.', ['%graph' => $label, '%state' => GraphRevisions::label($state)]));
        }
      }
      $graph->setEntitySettings($after)->save();
      $changed = TRUE;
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
   * Builds a table of checkboxes, a column per graph and a row per option.
   *
   * The header has two rows. The first row has one cell above all the graph columns, which says that the columns are
   * graphs. The second row has the label of each graph. The checkbox columns come first, then the option column. A
   * locked option is checked and cannot be unchecked.
   *
   * @param array<string, \Drupal\graph\Entity\Graph> $graphs
   *   The graphs, keyed by id.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $caption
   *   The caption of the table.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $option
   *   The header of the option column.
   * @param array<string, array{label: \Stringable, description: \Stringable, checked: \Closure(\Drupal\graph\Entity\Graph): bool, locked: bool}> $options
   *   The rows, keyed by option.
   *
   * @phpstan-return array<string|int, mixed>
   */
  private function matrix(array $graphs, \Stringable $caption, \Stringable $option, array $options): array {
    $table = [
      '#type' => 'table',
      '#caption' => $caption,
      '#header' => ($graphs === [] ? [] : [
        'graphs' => ['data' => $this->t('Graphs'), 'colspan' => \count($graphs), 'scope' => 'colgroup'],
      ]) + [
        'option' => $option,
      ],
      '#empty' => $this->t('There is nothing to choose.'),
    ];
    $rows = [];
    if ($graphs !== []) {
      foreach ($graphs as $graphId => $graph) {
        $rows['graphs'][$graphId] = [
          '#wrapper_attributes' => ['header' => TRUE, 'scope' => 'col'],
          '#plain_text' => (string) ($graph->label() ?? $graphId),
        ];
      }
      $rows['graphs']['option'] = ['#wrapper_attributes' => ['header' => TRUE]];
    }
    foreach ($options as $key => $row) {
      foreach ($graphs as $graphId => $graph) {
        $rows[$key][$graphId] = [
          '#type' => 'checkbox',
          '#title' => $this->t('%option for %graph', ['%option' => $row['label'], '%graph' => $graph->label() ?? $graphId]),
          '#title_display' => 'invisible',
          '#default_value' => $row['locked'] || $row['checked']($graph),
          '#disabled' => $row['locked'],
        ];
      }
      // The label and the description are block elements, so the label is above the description.
      $rows[$key]['option'] = [
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['form-item__label']],
          'text' => ['#plain_text' => (string) $row['label']],
        ],
        'description' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['form-item__description']],
          'text' => ['#plain_text' => (string) $row['description']],
        ],
      ];
    }

    return $table + $rows;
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
