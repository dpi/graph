<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\GraphTabLayout;
use Drupal\graph\Ui\Tab\NodeEdges;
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
   * @param array<string, scalar|list<scalar>>|null $nodeProps
   *   The node props as stored in the graph, or NULL when the node is not in the graph.
   * @param bool $nodePropertiesEnabled
   *   Whether the tab shows the node props. When disabled, the tab has no Node properties table.
   * @param \Drupal\graph\Ui\Tab\NodeEdges|null $edgesOut
   *   The edges out of the node. NULL when the edges were not read, for example when the node is not in the graph.
   * @param \Drupal\graph\Ui\Tab\NodeEdges|null $edgesIn
   *   The edges into the node. NULL when the edges were not read, for example when the node is not in the graph.
   * @param bool $edgePropertiesEnabled
   *   Whether the tab shows the edges of the node. When disabled, the tab has no Edge properties tables.
   * @param \Drupal\graph\Settings\GraphTabLayout $layout
   *   The layout of the tab.
   * @param RevisionControl\RevisionControl|null $control
   *   The revision control, or NULL when the graph records only the current state.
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
    public readonly ?array $nodeProps,
    public readonly bool $nodePropertiesEnabled,
    public readonly ?NodeEdges $edgesOut,
    public readonly ?NodeEdges $edgesIn,
    public readonly bool $edgePropertiesEnabled,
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
      GraphTabBlock::NodeProperties->value => $this->nodePropertiesEnabled ? $this->nodeProps() : NULL,
      GraphTabBlock::EdgePropertiesOut->value => !$this->edgePropertiesEnabled ? NULL : $this->edgeProps(
        edges: $this->edgesOut,
        title: new TranslatableMarkup('Edge properties out (@count)', ['@count' => \count($this->edgesOut->edges ?? [])]),
        empty: new TranslatableMarkup('The node has no edges out.'),
        capped: new TranslatableMarkup('Only the first @limit edges out of the node are listed.', ['@limit' => $this->edgesOut->limit ?? 0]),
      ),
      GraphTabBlock::EdgePropertiesIn->value => !$this->edgePropertiesEnabled ? NULL : $this->edgeProps(
        edges: $this->edgesIn,
        title: new TranslatableMarkup('Edge properties in (@count)', ['@count' => \count($this->edgesIn->edges ?? [])]),
        empty: new TranslatableMarkup('The node has no edges in.'),
        capped: new TranslatableMarkup('Only the first @limit edges into the node are listed.', ['@limit' => $this->edgesIn->limit ?? 0]),
      ),
    ];

    // The blocks are rendered in the layout only.
    return $build
      ->set('control', $this->control?->__invoke())
      ->set('map', NULL)
      ->set('usedBy', NULL)
      ->set('uses', NULL)
      ->set('nodeProps', NULL)
      ->set('edgesOut', NULL)
      ->set('edgesIn', NULL)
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
   *   The node props, as a key and value table in an open details element.
   */
  private function nodeProps(): array {
    return [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Node properties (@count)', ['@count' => \count($this->nodeProps ?? [])]),
      '#open' => TRUE,
      'content' => self::propsTable(
        props: $this->nodeProps ?? [],
        empty: $this->nodeProps === NULL ? new TranslatableMarkup('The node is not in the graph.') : new TranslatableMarkup('The node has no properties.'),
      ),
    ];
  }

  /**
   * Builds the tables of the edges of the node in one direction, in an open details element.
   *
   * Each edge has a key and value table, with the id of the node at the other end as the caption. $empty is the text
   * shown when the node is in the graph and has no edges in the direction. $capped is the note after the last table,
   * shown when the graph has more edges in the direction than the tables list.
   *
   * @phpstan-return array<string, mixed>
   */
  private function edgeProps(?NodeEdges $edges, TranslatableMarkup $title, TranslatableMarkup $empty, TranslatableMarkup $capped): array {
    $details = [
      '#type' => 'details',
      '#title' => $title,
      '#open' => TRUE,
      'edges' => \array_map(static fn (array $edge): array => self::propsTable(
        props: $edge['props'],
        empty: new TranslatableMarkup('The edge has no properties.'),
        caption: ['#prefix' => '<code>', '#plain_text' => (string) $edge['node'], '#suffix' => '</code>'],
      ), $edges->edges ?? []),
    ];
    if (($edges->edges ?? []) === []) {
      $details['empty'] = ['#markup' => $this->nodeProps === NULL ? new TranslatableMarkup('The node is not in the graph.') : $empty, '#prefix' => '<p>', '#suffix' => '</p>'];
    }
    if ($edges?->capped === TRUE) {
      $details['capped'] = ['#markup' => $capped, '#prefix' => '<p>', '#suffix' => '</p>'];
    }

    return $details;
  }

  /**
   * Builds a key and value table of props, sorted by key.
   *
   * $empty is the text of the table when there are no props.
   *
   * @phpstan-param array<string, scalar|list<scalar>> $props
   * @phpstan-param array<string, mixed>|null $caption
   * @phpstan-return array<string, mixed>
   */
  private static function propsTable(array $props, TranslatableMarkup $empty, ?array $caption = NULL): array {
    \ksort($props);
    $rows = [];
    foreach ($props as $key => $value) {
      $rows[] = [
        ['data' => ['#prefix' => '<code>', '#plain_text' => $key, '#suffix' => '</code>']],
        ['data' => ['#prefix' => '<code>', '#plain_text' => self::propValue($value), '#suffix' => '</code>']],
      ];
    }

    $table = [
      '#type' => 'table',
      '#header' => [new TranslatableMarkup('Key'), new TranslatableMarkup('Value')],
      '#rows' => $rows,
      '#empty' => $empty,
      '#attributes' => ['class' => ['graph-properties']],
    ];
    if ($caption !== NULL) {
      $table['#caption'] = $caption;
    }

    return $table;
  }

  /**
   * Formats a prop value for a table.
   *
   * A string is shown as stored in the graph. Any other value (a number, a boolean, a list) is shown as JSON.
   *
   * @phpstan-param scalar|list<scalar> $value
   */
  private static function propValue(mixed $value): string {
    return \is_string($value) ? $value : \json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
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
