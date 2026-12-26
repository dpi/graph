<?php

declare(strict_types=1);

namespace Drupal\graph\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphMenus;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\system\MenuInterface;

/**
 * Shows the Menus page, where the menus that the menu source reads are chosen.
 *
 * The page is a table with a row per menu. The first column has the default menus, which apply to every graph that has
 * the menu source. Each of those graphs has a column, and can be customised with menus that replace the default menus.
 *
 * @internal
 */
final class GraphMenusForm extends FormBase {

  /**
   * The key of the table row that has the box that customises each graph.
   *
   * A menu id has no underscore, so the key is not a menu id.
   */
  private const CUSTOMISE = 'customise_row';

  public function __construct(
    protected readonly GraphMenus $menus,
    protected readonly GraphSourceSettings $sourceSettings,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  public function getFormId(): string {
    return 'graph_menus';
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $menus = $this->siteMenus();
    $links = $this->graphLinks($menus);
    $graphs = $this->menus->graphs();
    $default = $this->sourceSettings->default(Bridge\Source\MenuGraphSource::class)->menus;

    // The checkbox columns come first, then the menu column, the same as on the Entities page.
    $form['menus'] = [
      '#type' => 'table',
      '#caption' => $this->t('Menus'),
      '#header' => [
        'default' => $this->t('Default'),
        ...\array_map(static fn (Graph $graph): string => (string) ($graph->label() ?? $graph->id()), $graphs),
        'menu' => $this->t('Menu'),
      ],
      '#empty' => $this->t('The site has no menus.'),
    ];

    // The first row has the box that customises each graph.
    $customised = [];
    $rows = [];
    if ($menus !== []) {
      $rows[self::CUSTOMISE]['default'] = [];
      foreach ($graphs as $graphId => $graph) {
        $customised[$graphId] = $this->sourceSettings->of($graph, Bridge\Source\MenuGraphSource::class)?->menus;
        $rows[self::CUSTOMISE][$graphId] = [
          '#type' => 'checkbox',
          '#title' => $this->t('Customise the menus of %graph', ['%graph' => $graph->label() ?? $graphId]),
          '#title_display' => 'invisible',
          '#default_value' => $customised[$graphId] !== NULL,
          '#parents' => ['graphs', $graphId, 'override'],
        ];
      }
      $rows[self::CUSTOMISE]['menu'] = $this->labelled(
        $this->t('Customise'),
        $this->t('The menus chosen for a customised graph replace the default menus for the graph.'),
      );
    }

    foreach ($menus as $menuId => $menu) {
      $label = (string) ($menu->label() ?? $menuId);
      $rows[$menuId]['default'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('%menu by default', ['%menu' => $label]),
        '#title_display' => 'invisible',
        '#default_value' => \in_array($menuId, $default, TRUE),
        '#parents' => ['menus', $menuId],
      ];
      foreach ($graphs as $graphId => $graph) {
        $rows[$menuId][$graphId] = [
          '#type' => 'checkbox',
          '#title' => $this->t('%menu for %graph', ['%menu' => $label, '%graph' => $graph->label() ?? $graphId]),
          '#title_display' => 'invisible',
          '#default_value' => \in_array($menuId, $customised[$graphId] ?? $default, TRUE),
          '#parents' => ['graphs', $graphId, 'menus', $menuId],
          // The box of a graph that is not customised cannot be changed.
          '#states' => [
            'disabled' => [':input[name="graphs[' . $graphId . '][override]"]' => ['checked' => FALSE]],
          ],
        ];
      }
      $rows[$menuId]['menu'] = [
        'link' => $links[$menuId] ?? [],
        'label' => ['#plain_text' => $label],
      ];
    }
    $form['menus'] += $rows;
    $form['menus_help'] = [
      '#type' => 'item',
      '#description' => $this->t('The default menus are read for every graph that is not customised. No menu is read when no menu is chosen. Seed the graph again after saving.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $changed = FALSE;
    $default = self::chosen($form_state->getValue('menus'));
    if ($default->menus !== $this->sourceSettings->default(Bridge\Source\MenuGraphSource::class)->menus) {
      $this->sourceSettings->setDefault(Bridge\Source\MenuGraphSource::class, $default);
      $changed = TRUE;
    }
    foreach ($this->menus->graphs() as $graphId => $graph) {
      $values = $form_state->getValue(['graphs', $graphId]);
      $values = \is_array($values) ? $values : [];
      $menus = empty($values['override']) ? NULL : self::chosen($values['menus'] ?? []);
      if ($menus?->menus !== $this->sourceSettings->of($graph, Bridge\Source\MenuGraphSource::class)?->menus) {
        $this->sourceSettings->set($graph, Bridge\Source\MenuGraphSource::class, $menus)->save();
        $changed = TRUE;
      }
    }

    $this->messenger()->addStatus($this->t('The configuration options have been saved.'));
    // A graph has the links of a menu only after the next seed.
    if ($changed) {
      $this->messenger()->addWarning($this->t('Rebuild the graph with <code>dr graph:seed</code> so that it reflects these changes.'));
    }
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
   * Gets the menus that are checked in the submitted checkboxes, keyed by menu id.
   */
  private static function chosen(mixed $value): Bridge\Source\MenuSettings {
    return new Bridge\Source\MenuSettings(menus: \array_map(\strval(...), \array_keys(\array_filter(\is_array($value) ? $value : []))));
  }

  /**
   * @return array<string, \Drupal\system\MenuInterface>
   *   The menus of the site, keyed by menu id, sorted by label.
   */
  private function siteMenus(): array {
    $menus = [];
    foreach ($this->entityTypeManager->getStorage('menu')->loadMultiple() as $id => $menu) {
      if ($menu instanceof MenuInterface) {
        $menus[(string) $id] = $menu;
      }
    }
    \uasort($menus, static fn (MenuInterface $a, MenuInterface $b): int => \strnatcasecmp((string) $a->label(), (string) $b->label()));

    return $menus;
  }

  /**
   * Builds the Graph link of each menu, shown before the label of the menu.
   *
   * A menu has a Graph link when the menu has a Graph page, and the user can open the page. The link is the icon that
   * the Graph tab and the reports show before a node (GraphTabNodeLink).
   *
   * @param array<string, \Drupal\system\MenuInterface> $menus
   *   The menus, keyed by menu id.
   *
   * @return array<string, array<string, mixed>>
   *   The link of each menu that has a Graph link, keyed by menu id.
   */
  private function graphLinks(array $menus): array {
    if (!isset(GraphRoutes::entityTypes($this->entityTypeManager)['menu'])) {
      return [];
    }

    $links = [];
    foreach ($menus as $id => $menu) {
      $url = GraphRoutes::entityUrl($menu);
      if ($url->access()) {
        $links[$id] = (new UiPinto\GraphTabNodeLink(url: $url->toString(), label: $this->t('View its graph')))();
      }
    }

    return $links;
  }

}
