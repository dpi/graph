<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphProfiling;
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
   * @phpstan-return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  private static function header(TranslatableMarkup $title, bool $perRow): array {
    return [
      $title,
      new TranslatableMarkup('Type'),
      new TranslatableMarkup('Path'),
      ...($perRow ? [new TranslatableMarkup('Timing')] : []),
      new TranslatableMarkup('Operations'),
    ];
  }

  /**
   * Gets the column headers of the Used by table for a profiling setting.
   *
   * @phpstan-return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  public static function usedByHeader(GraphProfiling $profiling): array {
    return self::header(new TranslatableMarkup('Used by'), $profiling->perRow());
  }

  /**
   * Builds the row of a usage, with the same columns as header().
   *
   * The row shows the node at the end of the usage, the type of that node, the path from the subject, and the
   * operations.
   *
   * @phpstan-return list<array{data: mixed}>
   */
  private function row(Bridge\Usage\Usage $usage, Node\NodeInterface $subject, bool $perRow): array {
    $node = $usage->end->node;
    $props = $usage->end->props;

    return [
      ['data' => [$this->graphLink($node), $this->entities->link($node, $props)]],
      ['data' => $this->entities->badge(['#markup' => $this->typeLabel($usage)], $this->entities->kind($node, $props))],
      ['data' => $this->entities->path($usage, $subject)],
      ...($perRow ? [['data' => \array_map($this->timings->line(...), $usage->timings)]] : []),
      ['data' => ['#type' => 'operations', '#links' => $this->entities->operations($node)]],
    ];
  }

  /**
   * Gets the label of the type of the node at the end of a usage.
   *
   * The label is the bundle and type, or the type only. A node without a `type`, such as a file on disk or a remote
   * resource, is labelled by the facets the node matches (GraphFacets::nodeLabel()).
   */
  private function typeLabel(Bridge\Usage\Usage $usage): \Stringable|string {
    $props = Bridge\Props\DrupalNodeProps::of($usage->end->props);
    $type = $props->type ?? '';
    if ($type === '') {
      return $this->facets->nodeLabel($usage->end->props);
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
