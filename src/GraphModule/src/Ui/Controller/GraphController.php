<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Controller;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Dpi\Graph\Profile;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Usage\UsageCounter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Graph tab of a graph node.
 *
 * The tab shows, in the layout of the node preset:
 * - a map of the nodes around the node (GraphNeighborhoodController). The map is shown when the user can view the map
 *   (GraphTabAccess::MAP_OPERATION) and the node is in the graph.
 * - the anchors that use the node.
 * - the nodes the node uses.
 * - the node props, when the settings enable the Properties table.
 *
 * The node preset decides what the tab lists and how far each search reaches (Preset, PresetConverter). The queries
 * are profiled as the profiling setting says (GraphProfiling).
 *
 * @internal
 */
final class GraphController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly Bridge\Usage\UsageResolver $usage,
    private readonly GraphStoreInterface $graph,
    private readonly GraphEntities $entities,
    private readonly GraphFacets $facets,
    private readonly GraphSettings $settings,
    private readonly UsageCounter $counter,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Gets the title of the page of a graph node (graph.node).
   *
   * The title is the entity label, the section label, or else the node id.
   */
  public function nodeTitle(Node\NodeInterface $subject): TranslatableMarkup {
    return $this->t('Graph of %label', ['%label' => self::label($subject)]);
  }

  /**
   * Gets the label of a node: the entity label, the section label, or else the node id.
   */
  private static function label(Node\NodeInterface $subject): string {
    return (string) match (TRUE) {
      $subject instanceof Bridge\Node\DrupalEntityNode => $subject->entity->label() ?? $subject->id(),
      $subject instanceof Bridge\Node\DrupalConfigEntityNode => $subject->label() ?? $subject->id(),
      $subject instanceof Bridge\Node\LayoutSectionNode => $subject->label(),
      default => $subject->id(),
    };
  }

  /**
   * Checks access to the page of a graph node (graph.node).
   *
   * For a node with an entity, or a section in the layout of an entity, the user needs the
   * GraphTabAccess::TAB_OPERATION operation on that entity. Any other node, as listed on any Graph tab, needs the
   * permission.
   */
  public function access(Node\NodeInterface $subject): AccessResultInterface {
    return AccessResult::allowedIf($this->entities->graphViewable($subject))->setCacheMaxAge(0);
  }

  /**
   * Shows the Graph tab of any node.
   *
   * The node is the node of an entity, from the entity tab, or any other node, by id (graph.node).
   *
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(Node\NodeInterface $subject, Preset $preset): array {
    $build = ($this->tab($subject, $preset))();
    // The graph changes without invalidating any cache tag.
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * Builds the Graph tab object of a node.
   *
   * The searches run as the node preset says, and the entities found are loaded.
   */
  public function tab(Node\NodeInterface $subject, Preset $preset): UiPinto\GraphTab {
    $usage = $this->usage->withProfiling($this->settings->profiling->profiling());
    $usedBy = $usage->usedBy($subject->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByReach);
    $uses = $usage->uses($subject->id(), $preset->usesAnchors, $preset->usesCarriers, reach: $preset->usesReach);

    $counts = $this->counter->forPreset($subject, $preset);

    $this->entities->preload(...$usedBy, ...$uses);

    $label = fn (array $selectors): string|\Stringable => $selectors === [] ? $this->t('nothing') : \implode(', ', \array_map($this->facets->selectorLabel(...), $selectors));

    $stored = $this->graph->loadNode($subject->id());

    return new UiPinto\GraphTab(
      map: $preset->mapEnabled() && $this->entities->mapViewable($subject) && $stored !== NULL ? UiPinto\GraphMap::create(
        subject: $subject->id(),
        label: self::label($subject),
        hops: $this->settings->neighborhoodHops,
        expandEnabled: $this->settings->mapExpandEnabled,
        expand: $this->settings->neighborhoodExpand,
        layout: $this->settings->mapLayout,
        buttonStyle: $this->settings->buttonStyle,
        softNavigation: $this->settings->mapSoftNavigationEnabled,
      ) : NULL,
      usedByAnchors: $label($preset->usedByAnchors),
      usedByCarriers: $label($preset->usedByCarriers),
      usesAnchors: $label($preset->usesAnchors),
      usesCarriers: $label($preset->usesCarriers),
      usedByDirect: $preset->usedByReach === Bridge\Usage\Reach::Direct,
      direct: $preset->usesReach === Bridge\Usage\Reach::Direct,
      usedBy: $this->usedBySection($usedBy, $counts->usedBy, $subject),
      uses: $this->section($this->t('Uses'), $this->t('It uses nothing.'), $uses, $counts->uses, $this->settings->profiling->perRow(), $subject),
      props: $stored?->props->toArray(),
      propertiesEnabled: $this->settings->propertiesEnabled,
      layout: $preset->layout,
    );
  }

  /**
   * Builds the Used by section of a node on its own, with the search, count and table of the Graph tab.
   */
  public function usedBy(Node\NodeInterface $subject, Preset $preset): UiPinto\GraphTabSection {
    $usedBy = $this->usage->withProfiling($this->settings->profiling->profiling())->usedBy($subject->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByReach);
    $this->entities->preload(...$usedBy);

    return $this->usedBySection($usedBy, $this->counter->usedBy($subject, $preset), $subject);
  }

  /**
   * Builds the Used by section from the search result.
   */
  private function usedBySection(Bridge\Usage\UsageResult $usedBy, int $count, Node\NodeInterface $subject): UiPinto\GraphTabSection {
    return $this->section($this->t('Used by'), $this->t('Nothing uses it.'), $usedBy, $count, $this->settings->profiling->perRow(), $subject);
  }

  /**
   * Gets the label for the node at the end of a usage.
   *
   * The label is the bundle and type, or the type only. A node without a `type`, such as a file on disk or a remote
   * resource, is labelled by the facets the node matches (GraphFacets::nodeLabel()).
   */
  private function usageType(Bridge\Usage\Usage $usage): \Stringable|string {
    $props = Bridge\Props\DrupalNodeProps::of($usage->end->props);
    $type = $props->type ?? '';
    if ($type === '') {
      return $this->facets->nodeLabel($usage->end->props);
    }

    $bundle = $props->bundle ?? '';
    return $bundle === '' ? $this->t('@type', ['@type' => $this->facets->label($type)]) : $this->t('@bundle (@type)', [
      '@bundle' => $this->facets->bundleLabel($type, $bundle),
      '@type' => $this->facets->label($type),
    ]);
  }

  /**
   * Builds the table for one direction (graph_tab_section).
   *
   * Each row shows the node at the other end, the path, and the operations.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The section title, also used for the first column.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $empty
   *   The text shown when the table is empty.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\UsageResult $usages
   *   The search result and timings.
   * @param int $count
   *   The count for the section title, with the reach of the preset count settings.
   * @param bool $perRow
   *   Whether to show the timings of the search and of each row, as well as the total.
   * @param \Dpi\Graph\Node\NodeInterface $subject
   *   The node the Graph tab is about.
   */
  private function section(TranslatableMarkup $title, TranslatableMarkup $empty, Bridge\Usage\UsageResult $usages, int $count, bool $perRow, Node\NodeInterface $subject): UiPinto\GraphTabSection {
    // The total is shown when the search was profiled. The timings of the search and of each row are shown when asked
    // for too.
    $profiled = $usages->search !== NULL && $perRow;
    $rows = [];
    $unlisted = 0;
    foreach ($usages as $usage) {
      if (!$this->entities->viewable($usage->end->node)) {
        $unlisted++;
        continue;
      }

      $rows[] = [
        ['data' => [$this->nodeLink($usage->end->node), $this->entities->link($usage->end->node, $usage->end->props)]],
        [
          'data' => $this->entities->badge([
            '#markup' => $this->usageType($usage),
          ], $this->entities->kind($usage->end->node, $usage->end->props)),
        ],
        ['data' => $this->entities->path($usage, $subject)],
        ...($profiled ? [['data' => \array_map($this->timing(...), $usage->timings)]] : []),
        ['data' => ['#type' => 'operations', '#links' => $this->entities->operations($usage->end->node)]],
      ];
    }

    return new UiPinto\GraphTabSection(
      title: $this->t('@title (@count)', ['@title' => $title, '@count' => $count]),
      table: [
        '#type' => 'table',
        '#header' => [$title, $this->t('Type'), $this->t('Path'), ...($profiled ? [$this->t('Timing')] : []), $this->t('Operations')],
        '#rows' => $rows,
        '#empty' => $empty,
      ],
      took: $usages->search === NULL ? NULL : \number_format((float) $usages->totalMs(), 2),
      // The connection that was searched, when the store knows.
      connection: $usages->connection,
      // With per row timings, the timing of the search, next to the timings of the rows.
      search: $profiled ? ['time' => $this->time($usages->search), 'query' => $usages->search->query] : NULL,
      unlisted: $unlisted,
      missingListed: $this->settings->missingEntitiesListed,
    );
  }

  /**
   * Builds an icon that links to the graph page of a node (graph.node).
   *
   * A row is listed only when the user can view the row node, with the same check as for the page subject.
   *
   * @return array<string, mixed>
   *   A render array (graph_tab_node_link).
   */
  private function nodeLink(Node\NodeInterface $node): array {
    return (new UiPinto\GraphTabNodeLink(
      url: Url::fromRoute('graph.node', ['subject' => $node->id()])->toString(),
      label: $this->t('View its graph'),
    ))();
  }

  /**
   * Builds the raw time of a query.
   *
   * The time is shown in milliseconds, with whether the query was shared, and the figures reported by the store when
   * there are any.
   *
   * @return array<string, mixed>
   *   A render array (graph_tab_timing): a line, with the query as the title.
   */
  private function timing(Bridge\Profile\Timing $timing): array {
    return (new UiPinto\GraphTabTiming(
      time: $this->time($timing),
      query: $timing->query,
    ))();
  }

  /**
   * Formats the time of a query as text.
   *
   * For example `0.81 ms`, `0.52 ms, shared`, or with the store figures
   * `0.81 ms, loaded 4 nodes and 3 edges in 0.22 ms, no cache`.
   */
  private function time(Bridge\Profile\Timing $timing): string {
    $text = (string) ($timing->shared
      ? $this->t('@ms ms, shared', ['@ms' => \number_format($timing->ms, 2)])
      : $this->t('@ms ms', ['@ms' => \number_format($timing->ms, 2)]));
    if ($timing->store === NULL) {
      return $text;
    }

    return (string) $this->t('@time, loaded @nodes and @edges in @load ms, @cache', [
      '@time' => $text,
      '@nodes' => $this->formatPlural($timing->store->nodes, '1 node', '@count nodes'),
      '@edges' => $this->formatPlural($timing->store->edges, '1 edge', '@count edges'),
      '@load' => \number_format($timing->store->ms, 2),
      '@cache' => match ($timing->store->cache) {
        Profile\CacheStatus::Hit => $this->t('from the cache'),
        Profile\CacheStatus::Miss => $this->t('not cached yet'),
        Profile\CacheStatus::Disabled => $this->t('no cache'),
      },
    ]);
  }

}
