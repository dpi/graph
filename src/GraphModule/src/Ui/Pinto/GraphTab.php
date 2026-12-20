<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Slots\Build;

/**
 * Shows the Graph tab of an entity (graph_tab), in the preset layout.
 *
 * @internal
 */
#[Css('graph-tab.css')]
final class GraphTab {

  use DrupalInvokableSlotsTrait;

  /**
   * The id of the element around the tab, which the revision control swaps (RevisionControl\RevisionControl).
   */
  public const HTML_ID = 'graph-tab';

  /**
   * @param GraphMap|null $map
   *   The map of the nodes around the entity. NULL when the layout has no map, or the user cannot view the map.
   * @param string|\Stringable $usedByAnchors
   *   The labels of the anchors Used by stops at, or "nothing".
   * @param string|\Stringable $usedByCarriers
   *   The labels of the carriers Used by passes through, or "nothing".
   * @param string|\Stringable $usesAnchors
   *   The labels of the anchors Uses stops at, or "nothing".
   * @param string|\Stringable $usesCarriers
   *   The labels of the carriers Uses passes through, or "nothing".
   * @param bool $usedByDirect
   *   Whether Used by lists only the nodes that reference the entity directly.
   * @param bool $direct
   *   Whether Uses lists only the nodes the entity references directly.
   * @param GraphTabSection $usedBy
   *   The Used by section.
   * @param GraphTabSection $uses
   *   The Uses section.
   * @param array<string, scalar|list<scalar>>|null $props
   *   The node props as stored in the graph, or NULL when the node is not in the graph.
   * @param bool $propertiesEnabled
   *   Whether the tab shows the node props. When disabled, the tab has no Properties table.
   * @param \Drupal\graph\Settings\GraphTabLayout $layout
   *   The layout of the tab.
   * @param RevisionControl\RevisionControl|null $control
   *   The revision control, or NULL when the graph records only the default revisions.
   */
  public function __construct(
    public readonly ?GraphMap $map,
    public readonly string|\Stringable $usedByAnchors,
    public readonly string|\Stringable $usedByCarriers,
    public readonly string|\Stringable $usesAnchors,
    public readonly string|\Stringable $usesCarriers,
    public readonly bool $usedByDirect,
    public readonly bool $direct,
    public readonly GraphTabSection $usedBy,
    public readonly GraphTabSection $uses,
    public readonly ?array $props,
    public readonly bool $propertiesEnabled,
    public readonly GraphTabLayout $layout,
    public readonly ?RevisionControl\RevisionControl $control = NULL,
  ) {
  }

  protected function build(Build $build): Build {
    // The map, with the core htmx integration for soft navigation (GraphMap). Each section is in a details element,
    // which is a render array, so the sections are built here.
    $map = $this->map === NULL ? NULL : ($this->map)();
    if ($map !== NULL && $this->map?->softNavigation) {
      $map['#attached']['library'][] = 'core/drupal.htmx';
    }
    $blocks = [
      GraphTabBlock::Map->value => $map,
      GraphTabBlock::UsedBy->value => self::details($this->usedBy),
      GraphTabBlock::Uses->value => self::details($this->uses),
      GraphTabBlock::Properties->value => $this->propertiesEnabled ? $this->props() : NULL,
    ];

    // The blocks are rendered in the layout only.
    return $build
      ->set('control', $this->control?->__invoke())
      ->set('map', NULL)
      ->set('usedBy', NULL)
      ->set('uses', NULL)
      ->set('props', NULL)
      ->set('layout', $this->rows($blocks));
  }

  /**
   * Gets the rows of the tab, without what has nothing to show.
   *
   * @param array<string, array<string, mixed>|null> $blocks
   *   The render array of each block, keyed by block value. NULL when not shown.
   *
   * @return list<GraphTabRow>
   *   The rows.
   */
  private function rows(array $blocks): array {
    $rows = [];
    $intro = FALSE;
    foreach ($this->layout->sections as $section) {
      $columns = [];
      $searches = FALSE;
      foreach ($section as $column) {
        $shown = [];
        foreach ($column as $block) {
          $searches = $searches || $block === GraphTabBlock::UsedBy || $block === GraphTabBlock::Uses;
          if (($build = $blocks[$block->value] ?? NULL) !== NULL) {
            $shown[] = $build;
          }
        }
        if ($shown !== []) {
          $columns[] = $shown;
        }
      }
      if ($columns === []) {
        continue;
      }
      $rows[] = GraphTabRow::create($columns, intro: $searches && !$intro);
      $intro = $intro || $searches;
    }

    return $rows;
  }

  /**
   * @return array<string, mixed>
   *   The node props, as a key and value table in an open details element. A string is shown as stored in the graph.
   *   Any other value (a number, a boolean, a list) is shown as JSON.
   */
  private function props(): array {
    $props = $this->props ?? [];
    \ksort($props);
    $rows = [];
    foreach ($props as $key => $value) {
      $rows[] = [
        ['data' => ['#prefix' => '<code>', '#plain_text' => $key, '#suffix' => '</code>']],
        ['data' => ['#prefix' => '<code>', '#plain_text' => \is_string($value) ? $value : \json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), '#suffix' => '</code>']],
      ];
    }

    return [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Properties (@count)', ['@count' => \count($rows)]),
      '#open' => TRUE,
      'content' => [
        '#type' => 'table',
        '#header' => [new TranslatableMarkup('Key'), new TranslatableMarkup('Value')],
        '#rows' => $rows,
        '#empty' => $this->props === NULL ? new TranslatableMarkup('The node is not in the graph.') : new TranslatableMarkup('The node has no properties.'),
      ],
    ];
  }

  /**
   * @return array<string, mixed>
   *   A section in an open details element, titled with the section label.
   */
  private static function details(GraphTabSection $section): array {
    return [
      '#type' => 'details',
      '#title' => $section->title,
      '#open' => TRUE,
      'content' => $section(),
    ];
  }

}
