<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Pinto;

/**
 * Shows the Features page.
 *
 * Each event listener of the entity source (EntityGraphListenersPass) is a feature (AsEntityGraphListener,
 * GraphFeature). The table has a column of checkboxes per graph, for whether the graph enables the feature
 * (Graph::listeners()). Each checkbox is saved as soon as the checkbox changes (htmx).
 *
 * Saving a graph rebuilds the container (via GraphConnectionsSubscriber). The container has a dispatcher with the enabled
 * features for the connection and namespace of each graph.
 *
 * @internal
 */
final class GraphListenersForm extends FormBase {

  public function __construct(
    protected readonly ModuleHandlerInterface $modules,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public function getFormId(): string {
    return 'graph_listeners';
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $graphs = $this->graphs();
    if ($graphs === []) {
      $this->messenger()->addWarning($this->t('Features are enabled per graph. <a href=":add">Add a graph</a> to continue.', [
        ':add' => Url::fromRoute('entity.graph.add_form')->toString(),
      ]));
    }

    // The header has a cell across the graph columns, which says the columns are graphs, above a row of graph labels.
    // The checkbox columns come first, then the feature column.
    $table = [
      '#type' => 'table',
      '#caption' => $this->t('Features'),
      '#header' => ($graphs === [] ? [] : [
        'graphs' => ['data' => $this->t('Graphs'), 'colspan' => \count($graphs), 'scope' => 'colgroup'],
      ]) + [
        'feature' => $this->t('Feature'),
      ],
      '#empty' => $this->t('There are no features.'),
    ];
    $rows = [];
    if ($graphs !== []) {
      foreach ($graphs as $graphId => $graph) {
        $rows['graphs'][$graphId] = [
          // A header cell (th) for the graph column.
          '#wrapper_attributes' => ['header' => TRUE, 'scope' => 'col'],
          '#plain_text' => (string) ($graph->label() ?? $graphId),
        ];
      }
      // An empty header cell, under the feature header.
      $rows['graphs']['feature'] = ['#wrapper_attributes' => ['header' => TRUE]];
    }
    foreach (\array_keys(Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES) as $id) {
      foreach ($graphs as $graphId => $graph) {
        $rows[$id][$graphId] = [
          '#type' => 'checkbox',
          '#title' => $this->t('Enable %feature for %graph', ['%feature' => $id, '%graph' => $graph->label() ?? $graphId]),
          '#title_display' => 'invisible',
          '#default_value' => \in_array($id, $graph->listeners(), TRUE),
        ];
      }
      $rows[$id]['feature'] = ($this->feature($id))();
    }

    $form['listeners'] = $table + $rows;

    $form['listeners_help'] = [
      '#type' => 'item',
      '#description' => $this->t('What each graph records about each piece of content comes from the features the graph enables. A feature no graph enables is disabled. Features of the files on disk find the file systems once, for every graph: enabled when any graph enables them. Requirements are the modules a feature needs enabled, and the packages and PHP extensions the feature needs installed. Integrations are optional modules: each adds to its feature when enabled. Seed the graph again after saving.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
      '#access' => $graphs !== [],
    ];

    // Checking a box saves the form, the same as Save. The request names no triggering element, so Save, the first
    // button, is the trigger. The attributes are on the form, the same as on the Connections form, so the change event
    // of a checkbox bubbles to the form. Only the messages in the response are swapped in, in place of the page
    // messages.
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
    $checked = (array) $form_state->getValue('listeners');
    $changed = FALSE;
    foreach ($this->graphs() as $graphId => $graph) {
      $before = $graph->listeners();
      $enabled = [];
      foreach (\array_keys(Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES) as $id) {
        $row = $checked[$id] ?? [];
        if (\is_array($row) && !empty($row[$graphId])) {
          $enabled[] = $id;
        }
      }
      $label = $graph->label() ?? $graphId;
      foreach (\array_diff($enabled, $before) as $id) {
        $this->messenger()->addStatus($this->t('Enabled the %feature feature for %graph.', ['%feature' => $id, '%graph' => $label]));
      }
      foreach (\array_diff($before, $enabled) as $id) {
        $this->messenger()->addStatus($this->t('Disabled the %feature feature for %graph.', ['%feature' => $id, '%graph' => $label]));
      }
      if (\array_diff($enabled, $before) !== [] || \array_diff($before, $enabled) !== []) {
        $graph->setListeners($enabled)->save();
        $changed = TRUE;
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

  /**
   * Builds a feature, by id.
   *
   * The feature shows what the feature finds, and whether what the feature needs and works with is available.
   */
  private function feature(string $id): Pinto\GraphFeature {
    $class = Bridge\DependencyInjection\EntityGraphListenersPass::LISTENER_CLASSES[$id];
    $attribute = Bridge\Source\EventListener\AsEntityGraphListener::of($class);
    $missing = $attribute?->missing() ?? [];

    $needs = [];
    foreach ($attribute->modules ?? [] as $module) {
      $needs[] = ['name' => $module, 'met' => $this->modules->moduleExists($module)];
    }
    foreach ([...$attribute->packages ?? [], ...\array_map(static fn (string $extension): string => 'ext-' . $extension, $attribute->extensions ?? [])] as $need) {
      $needs[] = ['name' => $need, 'met' => !\in_array($need, $missing, TRUE)];
    }

    $integrations = [];
    foreach ($attribute->integrations ?? [] as $module => $package) {
      $state = match (TRUE) {
        $this->modules->moduleExists($module) => 'enabled',
        Bridge\Source\EventListener\AsEntityGraphListener::installed($package) => 'installed',
        default => 'absent',
      };
      $integrations[] = [
        'module' => $module,
        'package' => $package,
        'state' => $state,
        'status' => match ($state) {
          'enabled' => $this->t('enabled'),
          'installed' => $this->t('installed, not enabled'),
          'absent' => $this->t('not installed'),
        },
      ];
    }

    return new Pinto\GraphFeature(
      $id,
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString -- the attribute contains an English sentence.
      $attribute !== NULL ? $this->t($attribute->description) : '',
      self::shortName($class),
      \array_map(static fn (array $listener): string => self::shortName($listener['event']), Bridge\DependencyInjection\EntityGraphListenersPass::listeners($class))
        |> \array_unique(...)
        |> \array_values(...),
      $needs,
      $integrations,
    );
  }

  /**
   * Gets a class name without the namespace.
   */
  private static function shortName(string $class): string {
    $at = \strrpos($class, '\\');

    return $at === FALSE ? $class : \substr($class, $at + 1);
  }

}
