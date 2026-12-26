<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Ui\Pinto as UiPinto;

/**
 * Builds the Used by and Uses sections of the Graph tab.
 *
 * A section has a title with a count, and a table with one row per usage. A usage the user cannot view has no row,
 * and is counted as unlisted.
 *
 * @internal
 */
final class UsageTable {

  use StringTranslationTrait;

  public function __construct(
    private readonly GraphEntities $entities,
    private readonly GraphFacets $facets,
    private readonly GraphSettings $settings,
    private readonly TimingText $timings,
  ) {
  }

  /**
   * Builds the Used by section.
   *
   * The count is the count for the section title, with the reach of the preset count settings.
   */
  public function usedBy(Bridge\Usage\UsageResult $usages, int $count, Node\NodeInterface $subject): UiPinto\GraphTabSection {
    return $this->section($this->t('Used by'), $this->t('Nothing uses it.'), $usages, $count, $subject);
  }

  /**
   * Builds the Uses section.
   *
   * The count is the count for the section title, with the reach of the preset count settings.
   */
  public function uses(Bridge\Usage\UsageResult $usages, int $count, Node\NodeInterface $subject): UiPinto\GraphTabSection {
    return $this->section($this->t('Uses'), $this->t('It uses nothing.'), $usages, $count, $subject);
  }

  /**
   * Builds the section for one direction (graph_tab_section).
   *
   * The title is also the header of the first column. $empty is the text shown when the table has no rows.
   */
  private function section(TranslatableMarkup $title, TranslatableMarkup $empty, Bridge\Usage\UsageResult $usages, int $count, Node\NodeInterface $subject): UiPinto\GraphTabSection {
    // The total time is shown when the search was profiled. The time of the search and of each row are shown when the
    // per row setting is on too.
    $perRow = $usages->search !== NULL && $this->settings->profiling->perRow();

    $rows = [];
    $unlisted = 0;
    foreach ($usages as $usage) {
      if ($this->entities->viewable($usage->end->node)) {
        $rows[] = $this->row($usage, $subject, $perRow);
      }
      else {
        $unlisted++;
      }
    }

    return new UiPinto\GraphTabSection(
      title: $this->t('@title (@count)', ['@title' => $title, '@count' => $count]),
      table: [
        '#type' => 'table',
        '#header' => self::header($title, $perRow),
        '#rows' => $rows,
        '#empty' => $empty,
        '#attributes' => ['class' => ['graph-usages']],
      ],
      took: $usages->search === NULL ? NULL : \number_format((float) $usages->totalMs(), 2),
      // The connection that was searched, when the store knows.
      connection: $usages->connection,
      search: $perRow ? ['time' => $this->timings->text($usages->search), 'query' => $usages->search->query] : NULL,
      unlisted: $unlisted,
      missingListed: $this->settings->missingEntitiesListed,
    );
  }

  /**
   * Gets the column headers. The Timing column is there with per row timings.
   *
   * $title is the header of the first column.
   *
   * @phpstan-return non-empty-list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  public static function header(TranslatableMarkup $title, bool $perRow): array {
    return [
      $title,
      new TranslatableMarkup('Type'),
      new TranslatableMarkup('Path'),
      ...($perRow ? [new TranslatableMarkup('Timing')] : []),
      new TranslatableMarkup('Operations'),
    ];
  }

  /**
   * Builds the row of a usage, with the same columns as header().
   *
   * The row shows the node at the end of the usage, the type of that node, the path from the subject, and the
   * operations.
   *
   * @phpstan-return list<array{data: mixed}>
   */
  public function row(Bridge\Usage\Usage $usage, Node\NodeInterface $subject, bool $perRow): array {
    return $this->cells(
      $usage->end,
      $this->entities->path($usage, $subject),
      $perRow ? \array_map($this->timings->line(...), $usage->timings) : NULL,
    );
  }

  /**
   * Builds the cells of the row of a node, with the same columns as header().
   *
   * The cells are the graph link and the label of the node, the type of the node, $path, $timing, and the operations
   * of the node. The row has no Timing cell when $timing is NULL.
   *
   * @phpstan-param array<mixed> $path
   * @phpstan-param array<mixed>|null $timing
   * @phpstan-return list<array{data: mixed}>
   */
  public function cells(Node\NodeWithProps $node, array $path, ?array $timing): array {
    return [
      ['data' => [$this->graphLink($node->node), $this->entities->link($node->node, $node->props)]],
      ['data' => $this->entities->badge(['#markup' => $this->typeLabel($node->props)], $this->entities->kind($node->node, $node->props))],
      ['data' => $path],
      ...($timing === NULL ? [] : [['data' => $timing]]),
      ['data' => ['#type' => 'operations', '#links' => $this->entities->operations($node->node)]],
    ];
  }

  /**
   * Gets the label of the type of a node.
   *
   * The label is the bundle and type, or the type only. A node without a `type`, such as a file on disk or a remote
   * resource, is labelled by the facets the node matches (GraphFacets::nodeLabel()).
   */
  private function typeLabel(Props\NodePropsInterface $nodeProps): \Stringable|string {
    $props = Bridge\Props\DrupalNodeProps::of($nodeProps);
    $type = $props->type ?? '';
    if ($type === '') {
      return $this->facets->nodeLabel($nodeProps);
    }

    $bundle = $props->bundle ?? '';
    if ($bundle === '') {
      return $this->t('@type', ['@type' => $this->facets->label($type)]);
    }

    return $this->t('@bundle (@type)', [
      '@bundle' => $this->facets->bundleLabel($type, $bundle),
      '@type' => $this->facets->label($type),
    ]);
  }

  /**
   * Builds an icon that links to the graph page of a node (graph.node).
   *
   * @return array<string, mixed>
   *   A render array (graph_tab_node_link).
   */
  private function graphLink(Node\NodeInterface $node): array {
    return (new UiPinto\GraphTabNodeLink(
      url: Url::fromRoute('graph.node', ['subject' => $node->id()])->toString(),
      label: $this->t('View its graph'),
    ))();
  }

}
